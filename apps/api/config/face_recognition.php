<?php

return [

    'enabled' => env('FACE_RECOGNITION_ENABLED', true),

    'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),

    /** Similarity threshold for SearchUsersByImage / SearchFaces (0–100). */
    'similarity_threshold' => (float) env('FACE_RECOGNITION_SIMILARITY', 90),

    /** Max faces to index per image (largest first). */
    'max_faces' => (int) env('FACE_RECOGNITION_MAX_FACES', 10),

    'quality_filter' => env('FACE_RECOGNITION_QUALITY_FILTER', 'AUTO'),

    /** Minimum faces on a person before guests see them in the strip. */
    'min_faces_for_visible_person' => (int) env('FACE_RECOGNITION_MIN_FACES', 1),

    /**
     * Minimum clarity score (1–10, see FaceQualityScorer) of a person's best face before guests see them.
     * Lower-scored people (usually blurred background faces) stay visible to the organizer only.
     */
    'min_quality_for_guest' => (int) env('FACE_RECOGNITION_MIN_GUEST_SCORE', 5),

];
