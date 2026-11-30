<?php

namespace App\Services\FaceRecognition;

/**
 * Face clarity score 1–10 from Rekognition FaceDetail (IndexFaces / DetectFaces, DEFAULT attributes).
 *
 * Inputs (all from Rekognition except image size):
 *  - Quality.Sharpness S (0–100)   → qSharp  = clamp(S / 80)
 *  - face size in px (short side)  → qSize   = clamp((px - 48) / (300 - 48))
 *    (falls back to box fraction × 3000px when image size is unknown)
 *  - Pose yaw / pitch (degrees)     → qPose   = clamp(1 - 0.6·|yaw|/90 - 0.4·|pitch|/90)
 *  - Quality.Brightness B (0–100)  → qBright = 1 - clamp(|B - 65| / 40)
 *  - Confidence C (0–100)          → qConf   = clamp((C - 90) / 10)
 *
 *  raw   = (0.50·qSharp + 0.20·qSize + 0.20·qPose + 0.10·qBright) × (0.6 + 0.4·qConf)
 *  score = clamp(round(1 + 9·raw), 1, 10)
 *
 * Sharpness dominates on purpose: a blurred background face must never become a profile picture.
 */
class FaceQualityScorer
{
    public const VERSION = 1;

    /**
     * @param array $detail Rekognition FaceDetail (Quality, Pose, Confidence, BoundingBox)
     * @param array{0:int,1:int}|null $imageSize oriented [width, height] in px
     * @return array{score:int, metrics:array<string, mixed>}
     */
    public static function score(array $detail, ?array $imageSize = null): array
    {
        $box = $detail['BoundingBox'] ?? [];
        $sharp = isset($detail['Quality']['Sharpness']) ? (float) $detail['Quality']['Sharpness'] : null;
        $bright = isset($detail['Quality']['Brightness']) ? (float) $detail['Quality']['Brightness'] : null;
        $yaw = (float) ($detail['Pose']['Yaw'] ?? 0);
        $pitch = (float) ($detail['Pose']['Pitch'] ?? 0);
        $roll = (float) ($detail['Pose']['Roll'] ?? 0);
        $conf = isset($detail['Confidence']) ? (float) $detail['Confidence'] : 99.0;

        $boxW = (float) ($box['Width'] ?? 0);
        $boxH = (float) ($box['Height'] ?? 0);
        if ($imageSize && $imageSize[0] > 0 && $imageSize[1] > 0) {
            $facePx = (int) round(min($boxW * $imageSize[0], $boxH * $imageSize[1]));
        } else {
            $facePx = (int) round(min($boxW, $boxH) * 3000);
        }

        $qSharp = $sharp === null ? 0.5 : self::clamp($sharp / 80);
        $qSize = self::clamp(($facePx - 48) / (300 - 48));
        $qPose = self::clamp(1 - 0.6 * abs($yaw) / 90 - 0.4 * abs($pitch) / 90);
        $qBright = $bright === null ? 0.7 : 1 - self::clamp(abs($bright - 65) / 40);
        $qConf = self::clamp(($conf - 90) / 10);

        $raw = (0.50 * $qSharp + 0.20 * $qSize + 0.20 * $qPose + 0.10 * $qBright) * (0.6 + 0.4 * $qConf);
        $score = (int) max(1, min(10, round(1 + 9 * $raw)));

        return [
            'score' => $score,
            'metrics' => [
                'v' => self::VERSION,
                'sharpness' => $sharp === null ? null : round($sharp, 1),
                'brightness' => $bright === null ? null : round($bright, 1),
                'yaw' => round($yaw, 1),
                'pitch' => round($pitch, 1),
                'roll' => round($roll, 1),
                'confidence' => round($conf, 2),
                'face_px' => $facePx,
                'raw' => round($raw, 3),
            ],
        ];
    }

    private static function clamp(float $v, float $min = 0.0, float $max = 1.0): float
    {
        return max($min, min($max, $v));
    }
}
