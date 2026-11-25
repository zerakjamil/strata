<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Strata Storage Path
    |--------------------------------------------------------------------------
    |
    | The directory where binary segment files (.seg) and the active manifest
    | will be stored.
    |
    */
    'path' => storage_path('strata'),

    /*
    |--------------------------------------------------------------------------
    | Vector Dimensions
    |--------------------------------------------------------------------------
    |
    | Dimensional length of dense vector embeddings (e.g. 384 for MiniLM/bge-small).
    |
    */
    'vector_dimension' => 384,

    /*
    |--------------------------------------------------------------------------
    | Reciprocal Rank Fusion Constant
    |--------------------------------------------------------------------------
    |
    | Smoothing constant k for reciprocal rank fusion scoring (default: 60).
    |
    */
    'rrf_k' => 60,

    /*
    |--------------------------------------------------------------------------
    | In-Process Persistent Worker Mode
    |--------------------------------------------------------------------------
    |
    | When running inside persistent runtimes (Laravel Octane / FrankenPHP /
    | Swoole / RoadRunner), Strata maintains active segment readers, stride
    | dictionaries, and bitmask handles hot in worker process memory.
    |
    */
    'persistent_worker' => true,

    /*
    |--------------------------------------------------------------------------
    | Autonomous LSM-Tree Compaction
    |--------------------------------------------------------------------------
    |
    | When enabled, Strata automatically monitors L0 delta segment accumulation
    | and consolidates fragmented segments into unified L1/L2 master segments
    | during Scout writes (after database commit), preventing segment sprawl
    | and maintaining sub-millisecond query latency with zero cron configuration.
    |
    */
    'auto_compact' => true,
    'compaction_threshold' => 4,
];
