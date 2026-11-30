<?php

namespace App\Services\FaceRecognition;

use Aws\Rekognition\RekognitionClient;
use App\Services\Helpers\FileService;
use App\Services\Helpers\LogService;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FaceRecognitionService
{
    private const REKOGNITION_MAX_BYTES = 5 * 1024 * 1024;

    private const REKOGNITION_S3_MAX_BYTES = 15 * 1024 * 1024;

    private RekognitionClient $client;

    private ?string $tempS3Key = null;

    public function __construct(?RekognitionClient $client = null)
    {
        $this->client = $client ?? new RekognitionClient([
            'version' => 'latest',
            'region' => config('face_recognition.region'),
        ]);
    }

    public function createCollection(string $collectionId): void
    {
        $this->client->createCollection([
            'CollectionId' => $collectionId,
        ]);
    }

    public function deleteCollection(string $collectionId): void
    {
        try {
            $this->client->deleteCollection([
                'CollectionId' => $collectionId,
            ]);
        } catch (Throwable $e) {
            LogService::init()->info('Rekognition deleteCollection skipped/failed', [
                'collection' => $collectionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{faceRecords: list<array{faceId: string, confidence: ?float, boundingBox: ?array, detail: array}>}
     */
    public function indexFaces(string $collectionId, string $path, string $externalImageId): array
    {
        try {
            $image = $this->buildImageInput($path);
            $result = $this->client->indexFaces([
                'CollectionId' => $collectionId,
                'Image' => $image,
                'ExternalImageId' => $externalImageId,
                'MaxFaces' => (int) config('face_recognition.max_faces', 10),
                'QualityFilter' => (string) config('face_recognition.quality_filter', 'AUTO'),
                // DEFAULT = BoundingBox, Confidence, Pose, Quality, Landmarks (used for the clarity score).
                'DetectionAttributes' => ['DEFAULT'],
            ]);

            $records = [];
            foreach ($result['FaceRecords'] ?? [] as $record) {
                $face = $record['Face'] ?? [];
                $faceId = $face['FaceId'] ?? null;
                if (!$faceId) {
                    continue;
                }
                $records[] = [
                    'faceId' => $faceId,
                    'confidence' => isset($face['Confidence']) ? (float) $face['Confidence'] : null,
                    'boundingBox' => $face['BoundingBox'] ?? null,
                    'detail' => (array) ($record['FaceDetail'] ?? []),
                ];
            }

            return ['faceRecords' => $records];
        } finally {
            $this->cleanupTempS3();
        }
    }

    /**
     * Read-only face detection (no indexing) — used to back-fill clarity scores.
     *
     * @return list<array> Rekognition FaceDetail records
     */
    public function detectFaces(string $path): array
    {
        try {
            $image = $this->buildImageInput($path);
            $result = $this->client->detectFaces([
                'Image' => $image,
                'Attributes' => ['DEFAULT'],
            ]);

            return array_values(array_map(fn ($d) => (array) $d, $result['FaceDetails'] ?? []));
        } finally {
            $this->cleanupTempS3();
        }
    }

    public function createUser(string $collectionId, string $userId): void
    {
        $this->client->createUser([
            'CollectionId' => $collectionId,
            'UserId' => $userId,
        ]);
    }

    public function deleteUser(string $collectionId, string $userId): void
    {
        try {
            $this->client->deleteUser([
                'CollectionId' => $collectionId,
                'UserId' => $userId,
            ]);
        } catch (Throwable $e) {
            LogService::init()->info('Rekognition deleteUser skipped/failed', [
                'collection' => $collectionId,
                'user' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param list<string> $faceIds
     */
    public function associateFaces(string $collectionId, string $userId, array $faceIds): void
    {
        if ($faceIds === []) {
            return;
        }

        $this->client->associateFaces([
            'CollectionId' => $collectionId,
            'UserId' => $userId,
            'FaceIds' => array_values($faceIds),
        ]);
    }

    /**
     * @return list<array{faceId: string, similarity: float}>
     */
    public function searchFaces(string $collectionId, string $faceId, float $threshold, int $maxFaces = 20): array
    {
        $result = $this->client->searchFaces([
            'CollectionId' => $collectionId,
            'FaceId' => $faceId,
            'FaceMatchThreshold' => $threshold,
            'MaxFaces' => $maxFaces,
        ]);

        $matches = [];
        foreach ($result['FaceMatches'] ?? [] as $match) {
            $id = $match['Face']['FaceId'] ?? null;
            if (!$id) {
                continue;
            }
            $matches[] = [
                'faceId' => $id,
                'similarity' => (float) ($match['Similarity'] ?? 0),
            ];
        }

        return $matches;
    }

    /**
     * @return array{userId: ?string, similarity: float}
     */
    public function searchUsersByImage(string $collectionId, string $bytes): array
    {
        $prepared = $this->prepareBytesForRekognition($bytes);
        $threshold = (float) config('face_recognition.similarity_threshold', 90);

        $result = $this->client->searchUsersByImage([
            'CollectionId' => $collectionId,
            'Image' => ['Bytes' => $prepared],
            'UserMatchThreshold' => $threshold,
            'MaxUsers' => 1,
        ]);

        $best = $result['UserMatches'][0] ?? null;
        if (!$best) {
            return ['userId' => null, 'similarity' => 0.0];
        }

        return [
            'userId' => $best['User']['UserId'] ?? null,
            'similarity' => (float) ($best['Similarity'] ?? 0),
        ];
    }

    private function buildImageInput(string $path): array
    {
        $s3Reference = $this->buildS3ObjectReference($path);
        if ($s3Reference !== null) {
            return $s3Reference;
        }

        $bytes = FileService::get($path);

        return [
            'Bytes' => $this->prepareBytesForRekognition($bytes),
        ];
    }

    private function buildS3ObjectReference(string $path): ?array
    {
        $bucket = config('filesystems.disks.s3.bucket');
        if (!$bucket) {
            return null;
        }

        if (FileService::getDefaultDisk() === FileService::$s3_disk && FileService::exists($path, FileService::$s3_disk)) {
            return [
                'S3Object' => [
                    'Bucket' => $bucket,
                    'Name' => $path,
                ],
            ];
        }

        if (!FileService::exists($path)) {
            return null;
        }

        $bytes = FileService::get($path);
        if (strlen($bytes) <= self::REKOGNITION_MAX_BYTES) {
            return null;
        }

        if (strlen($bytes) > self::REKOGNITION_S3_MAX_BYTES) {
            return null;
        }

        $this->tempS3Key = 'face-temp/' . ltrim($path, '/');
        Storage::disk(FileService::$s3_disk)->put($this->tempS3Key, $bytes);

        return [
            'S3Object' => [
                'Bucket' => $bucket,
                'Name' => $this->tempS3Key,
            ],
        ];
    }

    private function cleanupTempS3(): void
    {
        if ($this->tempS3Key === null) {
            return;
        }

        Storage::disk(FileService::$s3_disk)->delete($this->tempS3Key);
        $this->tempS3Key = null;
    }

    private function prepareBytesForRekognition(string $bytes): string
    {
        if (strlen($bytes) <= self::REKOGNITION_MAX_BYTES) {
            return $bytes;
        }

        if (!extension_loaded('gd')) {
            throw new \RuntimeException(
                'Image exceeds Rekognition 5MB byte-upload limit. Enable GD or use S3.'
            );
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new \RuntimeException('Failed to decode image for face recognition resize');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = sqrt(self::REKOGNITION_MAX_BYTES / strlen($bytes)) * 0.85;

        try {
            while ($scale >= 0.1) {
                $newWidth = max(1, (int) round($width * $scale));
                $newHeight = max(1, (int) round($height * $scale));
                $resized = imagecreatetruecolor($newWidth, $newHeight);
                if ($resized === false) {
                    break;
                }

                imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

                foreach ([85, 75, 65, 55] as $quality) {
                    ob_start();
                    imagejpeg($resized, null, $quality);
                    $output = ob_get_clean();

                    if ($output !== false && strlen($output) <= self::REKOGNITION_MAX_BYTES) {
                        imagedestroy($resized);
                        return $output;
                    }
                }

                imagedestroy($resized);
                $scale *= 0.75;
            }
        } finally {
            imagedestroy($source);
        }

        throw new \RuntimeException('Unable to compress image below Rekognition 5MB limit');
    }
}
