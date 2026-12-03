<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventAsset;
use App\Models\EventFaceCollection;
use App\Models\EventPerson;
use App\Models\EventPersonAsset;
use App\Models\Order;
use App\Models\User;
use App\Services\Enums\EventAssetTypeEnum;
use App\Services\Enums\MessagesEnum;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Enums\SubscriptionEnum;
use App\Services\FaceRecognition\EventPeopleService;
use App\Services\FaceRecognition\FaceRecognitionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class FacePeopleTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Event $event;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        config(['face_recognition.enabled' => true]);

        $this->user = new User();
        $this->user->role_id = RoleEnum::USER_ID;
        $this->user->first_name = 'Face';
        $this->user->last_name = 'Host';
        $this->user->email = 'face-host-' . uniqid() . '@example.com';
        $this->user->password = 'Password1';
        $this->user->status = StatusEnum::ACTIVE;
        $this->user->save();

        $this->order = new Order();
        $this->order->user_id = $this->user->id;
        $this->order->subscription_id = SubscriptionEnum::PREMIUM_ID;
        $this->order->status = StatusEnum::ACTIVE;
        $this->order->order_number = 'F' . substr(uniqid(), -10);
        $this->order->price = 300;
        $this->order->save();

        $this->event = new Event();
        $this->event->user_id = $this->user->id;
        $this->event->order_id = $this->order->id;
        $this->event->path = 'face-evt-' . Str::lower(Str::random(8));
        $this->event->name = 'Face Event';
        $this->event->status = StatusEnum::IN_PROGRESS;
        $this->event->save();

        EventFaceCollection::create([
            'event_id' => $this->event->id,
            'rekognition_collection_id' => 'test-collection-' . $this->event->id,
            'status' => EventFaceCollection::STATUS_READY,
        ]);
    }

    public function test_guest_people_hides_hidden_persons(): void
    {
        $visible = EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_vis',
            'display_name' => 'נועה',
            'is_hidden' => false,
            'photo_count' => 2,
        ]);
        EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_hid',
            'display_name' => 'מוסתר',
            'is_hidden' => true,
            'photo_count' => 3,
        ]);

        $res = $this->getJson("/api/events/{$this->event->path}/people");
        $res->assertOk();
        $people = $res->json('data.people');
        $this->assertCount(1, $people);
        $this->assertSame($visible->id, $people[0]['id']);
        $this->assertTrue($res->json('data.face_recognition.enabled'));
        $this->assertSame('ready', $res->json('data.face_recognition.status'));
    }

    public function test_classic_event_disables_face_recognition(): void
    {
        $this->order->subscription_id = SubscriptionEnum::CLASSIC_ID;
        $this->order->save();

        $res = $this->getJson("/api/events/{$this->event->path}/people");
        $res->assertOk();
        $this->assertFalse($res->json('data.face_recognition.enabled'));
        $this->assertSame([], $res->json('data.people'));
    }

    public function test_organizer_can_rename_and_hide(): void
    {
        $person = EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_a',
            'display_name' => null,
            'is_hidden' => false,
            'photo_count' => 1,
        ]);

        $rename = $this->actingAs($this->user, 'api')->patchJson(
            "/api/events/{$this->event->id}/people/{$person->id}",
            ['display_name' => 'יואב']
        );
        $rename->assertOk();
        $this->assertSame('יואב', $rename->json('data.name'));

        $hide = $this->actingAs($this->user, 'api')->patchJson(
            "/api/events/{$this->event->id}/people/{$person->id}",
            ['is_hidden' => true]
        );
        $hide->assertOk();
        $this->assertTrue($hide->json('data.is_hidden'));
    }

    public function test_organizer_merge_moves_assets(): void
    {
        $asset = $this->makeAsset('a.jpg');

        $source = EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_src',
            'display_name' => 'מקור',
            'is_hidden' => false,
            'photo_count' => 1,
        ]);
        $target = EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_tgt',
            'display_name' => 'יעד',
            'is_hidden' => false,
            'photo_count' => 0,
        ]);

        EventPersonAsset::create([
            'event_person_id' => $source->id,
            'event_asset_id' => $asset->id,
        ]);

        $rekognition = Mockery::mock(FaceRecognitionService::class);
        $rekognition->shouldReceive('associateFaces')->andReturnNull();
        $rekognition->shouldReceive('deleteUser')->andReturnNull();
        $this->app->instance(FaceRecognitionService::class, $rekognition);
        $this->app->instance(
            EventPeopleService::class,
            new EventPeopleService($rekognition)
        );

        $merge = $this->actingAs($this->user, 'api')->postJson(
            "/api/events/{$this->event->id}/people/merge",
            ['source_id' => $source->id, 'target_id' => $target->id]
        );
        $merge->assertOk();
        $this->assertDatabaseMissing('event_people', ['id' => $source->id]);
        $this->assertDatabaseHas('event_person_assets', [
            'event_person_id' => $target->id,
            'event_asset_id' => $asset->id,
        ]);
    }

    public function test_selfie_search_matches_person_via_users_api(): void
    {
        $asset = $this->makeAsset('b.jpg');

        $person = EventPerson::create([
            'event_id' => $this->event->id,
            'rekognition_user_id' => 'person_match',
            'display_name' => 'נועה',
            'is_hidden' => false,
            'photo_count' => 1,
        ]);
        EventPersonAsset::create([
            'event_person_id' => $person->id,
            'event_asset_id' => $asset->id,
        ]);

        $rekognition = Mockery::mock(FaceRecognitionService::class);
        $rekognition->shouldReceive('searchUsersByImage')
            ->once()
            ->andReturn(['userId' => 'person_match', 'similarity' => 95.5]);
        $this->app->instance(FaceRecognitionService::class, $rekognition);
        $this->app->instance(
            EventPeopleService::class,
            new EventPeopleService($rekognition)
        );

        $file = $this->fakeJpegUpload('selfie.jpg');

        $res = $this->post(
            "/api/events/{$this->event->path}/people/search-selfie",
            ['selfie' => $file],
            ['Accept' => 'application/json']
        );

        $res->assertOk();
        $this->assertSame($person->id, $res->json('data.person.id'));
        $this->assertSame(95.5, $res->json('data.similarity'));
        $this->assertCount(1, $res->json('data.assets'));
    }

    public function test_selfie_no_match_returns_error(): void
    {
        $rekognition = Mockery::mock(FaceRecognitionService::class);
        $rekognition->shouldReceive('searchUsersByImage')
            ->once()
            ->andReturn(['userId' => null, 'similarity' => 0.0]);
        $this->app->instance(FaceRecognitionService::class, $rekognition);
        $this->app->instance(
            EventPeopleService::class,
            new EventPeopleService($rekognition)
        );

        $file = $this->fakeJpegUpload('selfie.jpg');
        $res = $this->post(
            "/api/events/{$this->event->path}/people/search-selfie",
            ['selfie' => $file],
            ['Accept' => 'application/json']
        );

        $res->assertStatus(400);
        $this->assertStringContainsString(
            MessagesEnum::FACE_NO_MATCH,
            (string) $res->json('message')
        );
    }

    public function test_organizer_asset_map_lists_people_per_asset(): void
    {
        $a1 = $this->makeAsset('m1.jpg');
        $a2 = $this->makeAsset('m2.jpg');
        $this->makeAsset('m3.jpg');

        $p1 = EventPerson::create([
            'event_id' => $this->event->id, 'rekognition_user_id' => 'map_1',
            'display_name' => 'דנה', 'is_hidden' => false, 'photo_count' => 2,
        ]);
        $p2 = EventPerson::create([
            'event_id' => $this->event->id, 'rekognition_user_id' => 'map_2',
            'display_name' => null, 'is_hidden' => true, 'photo_count' => 1,
        ]);
        EventPersonAsset::create(['event_person_id' => $p1->id, 'event_asset_id' => $a1->id]);
        EventPersonAsset::create(['event_person_id' => $p2->id, 'event_asset_id' => $a1->id]);
        EventPersonAsset::create(['event_person_id' => $p1->id, 'event_asset_id' => $a2->id]);

        $res = $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/people/asset-map");
        $res->assertOk();
        $map = $res->json('data.assets');
        $this->assertSame([$p1->id, $p2->id], $map[(string) $a1->id]);
        $this->assertSame([$p1->id], $map[(string) $a2->id]);
        $this->assertCount(2, $map);
    }

    public function test_asset_map_is_empty_for_classic_event(): void
    {
        $this->order->subscription_id = SubscriptionEnum::CLASSIC_ID;
        $this->order->save();

        $res = $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/people/asset-map");
        $res->assertOk();
        $this->assertSame([], (array) $res->json('data.assets'));
    }

    public function test_asset_map_requires_event_owner(): void
    {
        $other = new User();
        $other->role_id = RoleEnum::USER_ID;
        $other->first_name = 'Other';
        $other->last_name = 'User';
        $other->email = 'face-other-' . uniqid() . '@example.com';
        $other->password = 'Password1';
        $other->status = StatusEnum::ACTIVE;
        $other->save();

        $res = $this->actingAs($other, 'api')->getJson("/api/events/{$this->event->id}/people/asset-map");
        $this->assertNotSame(200, $res->status());
    }

    public function test_organizer_asset_faces_returns_people_and_boxes(): void
    {
        $asset = $this->makeAsset('f1.jpg');
        $person = EventPerson::create([
            'event_id' => $this->event->id, 'rekognition_user_id' => 'face_1',
            'display_name' => 'יוסי', 'is_hidden' => false, 'photo_count' => 1,
        ]);
        \App\Models\EventFace::create([
            'event_id' => $this->event->id,
            'event_asset_id' => $asset->id,
            'rekognition_face_id' => 'rf-' . uniqid(),
            'event_person_id' => $person->id,
            'confidence' => 99.1,
            'bounding_box' => ['Left' => 0.2, 'Top' => 0.1, 'Width' => 0.3, 'Height' => 0.4],
            'clustered' => true,
        ]);
        \App\Models\EventFace::create([
            'event_id' => $this->event->id,
            'event_asset_id' => $asset->id,
            'rekognition_face_id' => 'rf-' . uniqid(),
            'event_person_id' => null,
            'confidence' => 90.0,
            'bounding_box' => ['Left' => 0.6, 'Top' => 0.1, 'Width' => 0.1, 'Height' => 0.1],
            'clustered' => false,
        ]);

        $res = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/people/asset/{$asset->id}/faces");
        $res->assertOk();
        $faces = $res->json('data.faces');
        $this->assertCount(1, $faces);
        $this->assertSame($person->id, $faces[0]['person_id']);
        $this->assertEqualsWithDelta(0.2, $faces[0]['box']['left'], 0.0001);
        $this->assertEqualsWithDelta(0.4, $faces[0]['box']['height'], 0.0001);
    }

    private function makeAsset(string $name): EventAsset
    {
        $asset = new EventAsset();
        $asset->event_id = $this->event->id;
        $asset->path = 'events/' . $this->event->id . '/' . $name;
        $asset->asset_type = EventAssetTypeEnum::IMAGE_ID;
        $asset->status = StatusEnum::ACTIVE;
        $asset->is_displayed = true;
        $asset->user_agent = 'phpunit';
        $asset->ip = '127.0.0.1';
        $asset->save();

        return $asset;
    }

    private function fakeJpegUpload(string $name): UploadedFile
    {
        // Minimal JPEG header bytes — avoids requiring PHP GD in CI/local.
        $bytes = base64_decode(
            '/9j/4AAQSkZJRgABAQAAAQABAAD/2wCEAAkGBxAQEBUQEBAVFRUVFRUVFRUVFRUWFxUXFhUYHSggGBolGxUVITEhJSkrLi4uFx8zODMtNygtLisBCgoKDg0OGxAQGy0lHyUtLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLf/AABEIAAEAAQMBIgACEQEDEQH/xAAbAAACAwEBAQAAAAAAAAAAAAADBAECBQYAB//EABUBAQEAAAAAAAAAAAAAAAAAAAAB/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQADAD8A0oA//9k='
        );

        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name;
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
