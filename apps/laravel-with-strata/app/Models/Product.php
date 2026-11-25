<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'strata_bench_products';

    public $timestamps = false;

    protected $fillable = [
        'title',
        'description',
        'price',
        'in_stock',
        'status',
        'slug',
        'sku',
    ];

    protected $casts = [
        'price' => 'float',
        'in_stock' => 'boolean',
    ];
}
