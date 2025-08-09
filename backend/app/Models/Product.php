<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OpenApi\Annotations as OA;

/**
 * @OA\Schema(
 *   schema="Product",
 *   required={"title","price"},
 *   @OA\Property(property="id", type="integer", format="int64"),
 *   @OA\Property(property="title", type="string"),
 *   @OA\Property(property="price", type="number", format="float"),
 *   @OA\Property(property="image_url", type="string", nullable=true),
 *   @OA\Property(property="created_at", type="string", format="date-time"),
 *   @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 */
class Product extends Model
{
    protected $fillable = [
        'title',
        'price',
        'image_url',
    ];

    protected $casts = [
        'price' => 'decimal:2',
    ];
}
