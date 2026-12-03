<?php

namespace App\Services\Seating\Layout;

use App\Exceptions\SeatingHttpException;
use App\Services\Ai\Ai;
use App\Services\Ai\Data\AiImage;
use App\Services\Ai\Data\AiMessage;
use App\Services\Guests\GuestCrmService;
use App\Services\Seating\SeatingEntitlement;
use Illuminate\Http\UploadedFile;

/**
 * Hall photo / sketch -> a PREVIEW of editable tables and fixtures. Nothing is saved here: the web builder shows the
 * preview, and only when the host confirms does it go through the normal autosave (PUT /seating, revision checked).
 * The image is resized/re-encoded in memory (drops EXIF/GPS) and never stored. Usage is logged by the AI layer.
 */
class LayoutImportService
{
    public const FEATURE = 'seating_layout_from_image';

    public function __construct(private ?GuestCrmService $crm = null)
    {
        $this->crm ??= new GuestCrmService();
    }

    public function fromImage(int $event_id, int $user_id, UploadedFile $file, string $hint = ''): array
    {
        $this->crm->assertAccess($event_id, $user_id);
        SeatingEntitlement::assert($event_id);

        [$bytes, $mime, $w, $h] = $this->prepare($file);

        $result = Ai::feature(self::FEATURE)
            ->forUser($user_id)
            ->forEvent($event_id)
            ->json(LayoutImportPrompt::schema(), [
                AiMessage::system(LayoutImportPrompt::system()),
                AiMessage::userWithImages(LayoutImportPrompt::user($w, $h, $hint), [AiImage::fromBinary($bytes, $mime, 'high')]),
            ], 'hall_layout');

        $data = $result->data;
        if (!($data['is_floor_plan'] ?? false) || ($data['tables'] ?? []) === []) {
            throw new SeatingHttpException('לא זיהינו שולחנות בתמונה. נסו צילום ישר יותר של תוכנית האולם, או שרטוט ברור.', 422, [
                'not_floor_plan' => !($data['is_floor_plan'] ?? false),
                'summary'        => mb_substr((string) ($data['summary'] ?? ''), 0, 200),
            ]);
        }

        $layout = LayoutGeometry::build(
            $data,
            $w,
            $h,
            (int) config('seating.layout_import.default_seats', 10),
            (int) config('seating.min_seats_per_table', 2),
            (int) config('seating.max_seats_per_table', 30)
        );
        $guessed = count(array_filter($data['tables'], fn ($t) => (int) ($t['seats'] ?? 0) === 0));

        return [
            'tables'     => $layout['tables'],
            'fixtures'   => $layout['fixtures'],
            'stats'      => [
                'tables'        => count($layout['tables']),
                'seats'         => array_sum(array_column($layout['tables'], 'seats')),
                'fixtures'      => count($layout['fixtures']),
                'seats_guessed' => $guessed,
                'spread'        => $layout['spread'],
            ],
            'summary'    => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 300),
            'confidence' => $data['confidence'] ?? 'medium',
            'image'      => ['width' => $w, 'height' => $h],
            'ai'         => [
                'model'      => $result->model,
                'tokens_in'  => $result->usage->input_tokens,
                'tokens_out' => $result->usage->output_tokens,
                'cost_usd'   => round($result->cost_usd, 6),
                'latency_ms' => $result->latency_ms,
                'prompt'     => LayoutImportPrompt::VERSION,
            ],
        ];
    }

    /**
     * Decode, fix the camera rotation, scale the long side down, re-encode (PNG for drawings, JPEG for photos).
     * @return array{0: string, 1: string, 2: int, 3: int}
     */
    private function prepare(UploadedFile $file): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);
        if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new SeatingHttpException('אפשר להעלות תמונה מסוג JPG, PNG או WebP', 422);
        }
        if (!function_exists('imagecreatefromstring')) {
            return [$raw, $info['mime'], (int) $info[0], (int) $info[1]];
        }
        $img = @imagecreatefromstring($raw);
        if (!$img) {
            throw new SeatingHttpException('לא הצלחנו לקרוא את התמונה', 422);
        }
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file->getRealPath());
            $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle) {
                $img = imagerotate($img, $angle, 0) ?: $img;
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $max = max(512, (int) config('seating.layout_import.max_side_px', 1600));
        if (max($w, $h) > $max) {
            $k = $max / max($w, $h);
            $img = imagescale($img, (int) round($w * $k), (int) round($h * $k), IMG_BICUBIC) ?: $img;
            $w = imagesx($img);
            $h = imagesy($img);
        }
        ob_start();
        if ($info['mime'] === 'image/png') {
            imagepng($img, null, 6);
            $mime = 'image/png';
        } else {
            imagejpeg($img, null, 85);
            $mime = 'image/jpeg';
        }
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return [$bytes, $mime, $w, $h];
    }
}
