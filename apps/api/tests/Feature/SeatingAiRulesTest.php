<?php

namespace Tests\Feature;

use App\Models\AiSeatingRun;
use App\Models\AiUsageLog;
use App\Models\EventGuestGroup;
use App\Models\SeatingAssignment;
use App\Services\Ai\Ai;
use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Seating\Ai\SeatingAiPrompt;
use App\Services\Seating\Layout\LayoutGeometry;
use App\Services\Seating\SeatingPacker;
use App\Services\Seating\SeatingRulesCompiler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Concerns\CreatesSeatingHost;
use Tests\TestCase;

/**
 * Smart arrange v2 (the AI writes rules, code seats) and hall photo -> layout, with a faked AI client.
 */
class SeatingAiRulesTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesSeatingHost;

    private FakeDriver $fake;

    private array $t = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeHost('seatrules');
        config(['seating.enabled' => true, 'seating.ai.provider' => 'ai', 'seating.ai.strategy' => 'rules', 'seating.ai.runs_per_event' => 5]);
        $this->fake = Ai::fake();
    }

    /** 4 tables: a,b next to the dance floor (top), c,d next to the door (bottom). */
    private function seedHall(): array
    {
        $fam = EventGuestGroup::create(['event_id' => $this->event->id, 'name' => 'משפחה', 'side' => 'bride']);
        $army = EventGuestGroup::create(['event_id' => $this->event->id, 'name' => 'צבא', 'side' => 'groom']);
        $g = [
            'grandma' => $this->guest('סבתא רחל', 1, ['group_id' => $fam->id, 'notes' => 'כיסא גלגלים', 'phone' => '0501234567', 'email' => 'secret@example.com']),
            'carer'   => $this->guest('אנה', 1),
            'f1'      => $this->guest('דוד כהן', 3, ['group_id' => $fam->id]),
            'f2'      => $this->guest('יעל כהן', 2, ['group_id' => $fam->id]),
            'a1'      => $this->guest('תומר', 1, ['group_id' => $army->id]),
            'a2'      => $this->guest('גיא', 1, ['group_id' => $army->id]),
            'a3'      => $this->guest('ליאור', 2, ['group_id' => $army->id]),
            'ex1'     => $this->guest('דנה', 1),
            'ex2'     => $this->guest('יוסי', 1),
        ];
        $res = $this->api('PUT', '/seating', [
            'revision' => 0,
            'tables'   => [
                ['key' => 'a', 'label' => '1', 'shape' => 'round', 'seats' => 6, 'x' => 0, 'y' => 0, 'w' => 160, 'h' => 160],
                ['key' => 'b', 'label' => '2', 'shape' => 'round', 'seats' => 6, 'x' => 400, 'y' => 0, 'w' => 160, 'h' => 160],
                ['key' => 'c', 'label' => '3', 'shape' => 'round', 'seats' => 6, 'x' => 0, 'y' => 1200, 'w' => 160, 'h' => 160],
                ['key' => 'd', 'label' => '4', 'shape' => 'round', 'seats' => 6, 'x' => 400, 'y' => 1200, 'w' => 160, 'h' => 160],
            ],
            'fixtures' => [
                ['id' => 'dance', 'kind' => 'dance', 'label' => 'רחבה', 'x' => 0, 'y' => 200, 'w' => 600, 'h' => 200],
                ['id' => 'door', 'kind' => 'door', 'label' => 'כניסה', 'x' => 0, 'y' => 1450, 'w' => 200, 'h' => 56],
            ],
            'assignments' => [],
        ])->assertOk();
        $this->t = $res->json('data.key_map');

        return [$g, $fam, $army];
    }

    private function rule(string $type, array $guests = [], array $groups = [], string $target = 'none', array $tables = [], string $strength = 'must'): array
    {
        return ['type' => $type, 'strength' => $strength, 'guest_ids' => $guests, 'group_ids' => $groups, 'target' => $target,
            'table_ids' => $tables, 'source' => 'בקשה', 'explanation' => $type];
    }

    public function test_ai_writes_rules_and_code_seats_everyone_within_capacity(): void
    {
        [$g, $fam, $army] = $this->seedHall();
        $this->fake->push([
            'rules' => [
                $this->rule('near', [$g['grandma']->id], [], 'door'),
                $this->rule('together', [$g['carer']->id, $g['grandma']->id]),
                $this->rule('near', [], [$army->id], 'dance'),
                $this->rule('apart', [$g['ex1']->id, $g['ex2']->id]),
                $this->rule('at_table', [$g['ex1']->id], [], 'none', [$this->t['b']]),
                ['explanation' => 'הדוד ליד הכניסה'] + $this->rule('near', [99999999], [], 'door'), // hallucinated guest -> dropped + reported
                $this->rule('near', [$g['a1']->id], [], 'stage'),         // no stage on the map -> reported
            ],
            'unresolved' => [['request' => 'הדוד מאילת ליד הבר', 'reason' => 'לא נמצא אורח כזה']],
            'summary'    => 'סבתא ליד הכניסה, הצבא ליד הרחבה',
        ]);

        $res = $this->api('POST', '/seating/ai/runs', ['engine' => 'ai', 'mode' => 'reshuffle', 'instructions' => 'סבתא רחל ליד הכניסה'])->assertCreated();
        $run = $res->json('data.run');
        $this->assertSame('rules', $run['strategy']);
        $this->assertSame('fake', $run['provider']);
        $at = collect($run['proposal'])->pluck('table_id', 'guest_id');

        // every eligible guest seated, no table over its seats
        $this->assertCount(9, $run['proposal']);
        $party = collect($g)->mapWithKeys(fn ($x) => [$x->id => $x->party_size]);
        foreach (collect($run['proposal'])->groupBy('table_id') as $rows) {
            $this->assertLessThanOrEqual(6, $rows->sum(fn ($a) => $party[$a['guest_id']]));
        }
        // the rules were followed by the packer
        $this->assertContains($at[$g['grandma']->id], [$this->t['c'], $this->t['d']]);
        $this->assertSame($at[$g['grandma']->id], $at[$g['carer']->id]);
        foreach (['a1', 'a2', 'a3'] as $k) {
            $this->assertContains($at[$g[$k]->id], [$this->t['a'], $this->t['b']]);
        }
        $this->assertNotSame($at[$g['ex1']->id], $at[$g['ex2']->id]);
        $this->assertSame($this->t['b'], $at[$g['ex1']->id]);
        $this->assertSame('rules', collect($run['proposal'])->firstWhere('guest_id', $g['grandma']->id)['source']);
        $this->assertStringContainsString('ליד הכניסה', collect($run['proposal'])->firstWhere('guest_id', $g['grandma']->id)['reason']);

        // code checked every rule against the result
        $rules = collect($run['explanation']['rules']);
        $this->assertCount(5, $rules);
        $this->assertSame(['met'], $rules->pluck('status')->unique()->values()->all());
        $this->assertSame('סבתא ליד הכניסה, הצבא ליד הרחבה', $run['explanation']['summary']);
        $reasons = collect($run['explanation']['unresolved'])->pluck('reason')->all();
        $this->assertContains('לא נמצא אורח כזה', $reasons);
        $this->assertContains('לא נמצאו האורחים שהבקשה מזכירה', $reasons);
        $this->assertContains('אין הבמה במפה', $reasons);

        // preview only: nothing seated until the host applies
        $this->assertSame(0, SeatingAssignment::count() - SeatingAssignment::whereNotIn('guest_id', collect($g)->pluck('id'))->count());
        $this->api('POST', "/seating/ai/runs/{$run['id']}/apply")->assertOk();
        $this->assertSame(9, SeatingAssignment::whereIn('guest_id', collect($g)->pluck('id'))->count());

        // the request: rules schema, compact data without phone/email, usage logged to this user + event
        $req = $this->fake->requests[0];
        $this->assertSame('seating_rules', $req->json_schema['name']);
        $this->assertSame('grok-4.20-0309-non-reasoning', $req->model);
        $payload = json_encode($req->input, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('סבתא רחל ליד הכניסה', $payload);
        $this->assertStringContainsString('כיסא גלגלים', $payload);
        $this->assertStringNotContainsString('0501234567', $payload);
        $this->assertStringNotContainsString('secret@example.com', $payload);
        $log = AiUsageLog::where('event_id', $this->event->id)->where('feature', 'seating_arrange')->sole();
        $this->assertSame([$this->user->id, 'ok'], [$log->user_id, $log->status]);
        $this->assertSame(SeatingAiPrompt::VERSION_RULES, AiSeatingRun::find($run['id'])->prompt_version);
    }

    public function test_impossible_rules_are_reported_not_forced(): void
    {
        [$g, $fam, $army] = $this->seedHall();
        $everyone = collect($g)->pluck('id')->all(); // 13 people, tables of 6
        $this->fake->push(['rules' => [
            $this->rule('together', $everyone),
            $this->rule('apart', [$g['a1']->id]),                    // one side only
            $this->rule('at_table', [$g['a1']->id], [], 'none', [123456789]),
        ], 'unresolved' => [], 'summary' => '']);

        $run = $this->api('POST', '/seating/ai/runs', ['engine' => 'ai', 'mode' => 'reshuffle'])->assertCreated()->json('data.run');
        $this->assertCount(9, $run['proposal']);
        $rule = $run['explanation']['rules'][0];
        $this->assertSame(['together', 'prefer'], [$rule['type'], $rule['strength']]); // downgraded, not a hard rule
        $this->assertContains($rule['status'], ['partial', 'unmet']);
        $reasons = implode(' | ', collect($run['explanation']['unresolved'])->pluck('reason')->all());
        $this->assertStringContainsString('יותר מדי אנשים לשולחן אחד', $reasons);
        $this->assertStringContainsString('צריך לפחות שני צדדים', $reasons);
        $this->assertStringContainsString('השולחן שצוין לא קיים', $reasons);
    }

    public function test_invalid_model_output_fails_the_run_without_spending_quota(): void
    {
        $this->seedHall();
        $this->fake->push(['rules' => 'nope']);
        $this->api('POST', '/seating/ai/runs', ['engine' => 'ai'])->assertStatus(502);
        $this->assertSame('failed', AiSeatingRun::where('event_id', $this->event->id)->sole()->status);
        $this->api('GET', '/seating/ai/quota')->assertJsonPath('data.used', 0)->assertJsonPath('data.remaining', 5);
    }

    public function test_mock_provider_reads_guest_notes_without_a_key(): void
    {
        [$g] = $this->seedHall();
        config(['seating.ai.provider' => 'mock']);
        $run = $this->api('POST', '/seating/ai/runs', ['engine' => 'ai', 'mode' => 'reshuffle'])->assertCreated()->json('data.run');
        $this->assertSame('mock', $run['provider']);
        $this->assertSame('near', $run['explanation']['rules'][0]['type']);
        $this->assertContains(collect($run['proposal'])->firstWhere('guest_id', $g['grandma']->id)['table_id'], [$this->t['c'], $this->t['d']]);
        $this->assertSame([], $this->fake->requests);
    }

    public function test_packer_preferences_and_affinity_are_soft(): void
    {
        $tables = [['id' => 1, 'label' => '1', 'seats' => 4, 'side' => null], ['id' => 2, 'label' => '2', 'seats' => 4, 'side' => null]];
        $guests = [
            ['id' => 10, 'party' => 2, 'group_id' => null, 'side' => null],
            ['id' => 11, 'party' => 2, 'group_id' => null, 'side' => null],
            ['id' => 12, 'party' => 2, 'group_id' => null, 'side' => null],
        ];
        // 10 wants table 2, 11 prefers to sit with 10 (soft), 12 has no wish: 10 + 11 share table 2, 12 still gets a seat
        $r = (new SeatingPacker())->pack($tables, $guests, [], [], [10 => [2 => 100.0]], [11 => [10 => true], 10 => [11 => true]]);
        $at = collect($r['assignments'])->pluck('table_id', 'guest_id');
        $this->assertSame(2, $at[10]);
        $this->assertSame(2, $at[11]);
        $this->assertSame(1, $at[12]);
        $this->assertSame([], $r['unplaced']);
    }

    /* ───────────── photo -> layout ───────────── */

    private function plan(): UploadedFile
    {
        $img = imagecreatetruecolor(800, 500);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $path = tempnam(sys_get_temp_dir(), 'plan') . '.png';
        imagepng($img, $path);

        return new UploadedFile($path, 'plan.png', 'image/png', null, true);
    }

    private function layoutAnswer(array $over = []): array
    {
        return array_merge([
            'is_floor_plan' => true, 'confidence' => 'high', 'summary' => 'שלושה שולחנות ורחבה', 'default_seats' => 10,
            'tables' => [
                ['shape' => 'round', 'seats' => 12, 'label' => '1', 'x' => 200, 'y' => 300, 'w' => 80, 'h' => 120, 'rot' => 0],
                ['shape' => 'round', 'seats' => 0, 'label' => '', 'x' => 210, 'y' => 320, 'w' => 80, 'h' => 120, 'rot' => 0], // overlaps table 1
                ['shape' => 'rect', 'seats' => 20, 'label' => 'שולחן כבוד', 'x' => 500, 'y' => 80, 'w' => 300, 'h' => 60, 'rot' => 0],
            ],
            'fixtures' => [
                ['kind' => 'label', 'label' => 'רחבת ריקודים', 'x' => 500, 'y' => 500, 'w' => 300, 'h' => 300],
                ['kind' => 'dance', 'label' => '', 'x' => 510, 'y' => 510, 'w' => 200, 'h' => 200], // same area twice
                ['kind' => 'door', 'label' => 'כניסה', 'x' => 50, 'y' => 950, 'w' => 100, 'h' => 30],
            ],
        ], $over);
    }

    public function test_compiler_merges_a_request_split_per_person(): void
    {
        $problem = [
            'guests' => [
                ['id' => 1, 'party' => 1, 'group_id' => null, 'side' => null],
                ['id' => 2, 'party' => 1, 'group_id' => null, 'side' => null],
                ['id' => 3, 'party' => 1, 'group_id' => null, 'side' => null],
            ],
            'tables' => [
                ['id' => 1, 'label' => '1', 'seats' => 10, 'x' => 100, 'y' => 100],
                ['id' => 2, 'label' => '2', 'seats' => 10, 'x' => 900, 'y' => 900],
            ],
            'fixtures' => [['kind' => 'door', 'x' => 0, 'y' => 0, 'w' => 40, 'h' => 40]],
        ];
        $near = fn (int $id) => ['type' => 'near', 'strength' => 'must', 'guest_ids' => [$id], 'group_ids' => [], 'target' => 'door', 'table_ids' => [], 'source' => 'סבא וסבתא ליד הכניסה', 'explanation' => 'סבא וסבתא ליד הכניסה'];
        $apart = ['type' => 'apart', 'strength' => 'must', 'guest_ids' => [1, 3], 'group_ids' => [], 'target' => null, 'table_ids' => [], 'source' => 'x', 'explanation' => 'לא יחד'];
        $c = (new SeatingRulesCompiler($problem))->compile(['rules' => [$near(1), $near(2), $apart, $apart], 'unresolved' => []]);

        $this->assertCount(3, $c['rules']); // two "near" lines become one; together/apart are never merged
        $this->assertSame([1, 2], $c['rules'][0]['guest_ids']);
        $this->assertSame([1 => [1 => 140.0], 2 => [1 => 140.0]], array_map(fn ($p) => array_filter($p, fn ($v) => $v > 0), $c['prefs']));
    }

    public function test_photo_import_returns_an_editable_preview_and_saves_nothing(): void
    {
        $this->seedHall();
        $this->fake->push($this->layoutAnswer());
        $res = $this->actingAs($this->user, 'api')->post("/api/events/{$this->event->id}/seating/layout/from-image", ['image' => $this->plan()], ['Accept' => 'application/json'])->assertOk();
        $data = $res->json('data');

        $this->assertSame(3, $data['stats']['tables']);
        $this->assertSame(12 + 10 + 20, $data['stats']['seats']);
        $this->assertSame(1, $data['stats']['seats_guessed']);
        $this->assertSame(['שולחן 1', 'שולחן 2', 'שולחן כבוד'], collect($data['tables'])->pluck('label')->sort()->values()->all());
        $this->assertSame(['dance', 'door'], collect($data['fixtures'])->pluck('kind')->sort()->values()->all());
        // no two tables overlap after the code spreads them
        $boxes = $data['tables'];
        for ($i = 0; $i < count($boxes); $i++) {
            for ($j = $i + 1; $j < count($boxes); $j++) {
                $a = $boxes[$i];
                $b = $boxes[$j];
                $this->assertTrue($a['x'] + $a['w'] <= $b['x'] || $b['x'] + $b['w'] <= $a['x'] || $a['y'] + $a['h'] <= $b['y'] || $b['y'] + $b['h'] <= $a['y'], 'tables overlap');
            }
        }
        // the plan on the server did not change
        $state = $this->api('GET', '/seating')->json('data');
        $this->assertCount(4, $state['tables']);
        $this->assertSame(1, $state['revision']);

        // image sent once to the vision_fast model, logged as seating_layout_from_image
        $req = $this->fake->requests[0];
        $this->assertSame(config('ai.models.vision_fast'), $req->model);
        $this->assertSame('hall_layout', $req->json_schema['name']);
        $this->assertSame('image', $req->input[1]['content'][1]['type']);
        $this->assertStringStartsWith('data:image/png;base64,', $req->input[1]['content'][1]['url']);
        $this->assertSame(1, AiUsageLog::where('event_id', $this->event->id)->where('feature', 'seating_layout_from_image')->count());

        // the preview saves through the normal autosave
        $tables = array_map(fn ($t) => $t + ['side' => null], $data['tables']);
        $this->api('PUT', '/seating', ['revision' => 1, 'tables' => $tables, 'fixtures' => $data['fixtures'], 'assignments' => []])->assertOk()
            ->assertJsonPath('data.revision', 2)->assertJsonCount(3, 'data.tables');
    }

    public function test_photo_import_rejects_non_plans_bad_files_and_strangers(): void
    {
        $this->seedHall();
        $url = "/api/events/{$this->event->id}/seating/layout/from-image";

        $this->fake->push($this->layoutAnswer(['is_floor_plan' => false, 'tables' => [], 'fixtures' => []]));
        $this->actingAs($this->user, 'api')->post($url, ['image' => $this->plan()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('data.not_floor_plan', true);

        $txt = UploadedFile::fake()->createWithContent('plan.png', 'not an image');
        $this->actingAs($this->user, 'api')->post($url, ['image' => $txt], ['Accept' => 'application/json'])->assertStatus(422);

        $other = $this->makeUser('stranger');
        $this->actingAs($other, 'api')->post($url, ['image' => $this->plan()], ['Accept' => 'application/json'])->assertStatus(400); // same as every seating route

        config(['seating.enabled' => false]);
        $this->actingAs($this->user, 'api')->post($url, ['image' => $this->plan()], ['Accept' => 'application/json'])->assertStatus(403);
        $this->assertCount(1, $this->fake->requests); // only the first upload reached the model
    }

    public function test_layout_geometry_sizes_match_the_web_builder(): void
    {
        // same numbers as applySize() in apps/web/src/helpers/seating/engine.ts
        $this->assertSame([148, 148], LayoutGeometry::tableSize('round', 10));
        $this->assertSame([159, 159], LayoutGeometry::tableSize('round', 12));
        $this->assertSame([152, 124], LayoutGeometry::tableSize('rect', 8));
        $clean = LayoutGeometry::cleanFixtures([
            ['kind' => 'label', 'label' => 'ENTRANCE', 'x' => 100, 'y' => 900, 'w' => 100, 'h' => 30],
            ['kind' => 'door', 'label' => 'כניסה', 'x' => 110, 'y' => 905, 'w' => 120, 'h' => 30],
            ['kind' => 'label', 'label' => 'מטבח', 'x' => 900, 'y' => 900, 'w' => 100, 'h' => 80],
        ]);
        $this->assertSame(['door', 'label'], array_column($clean, 'kind'));
    }
}
