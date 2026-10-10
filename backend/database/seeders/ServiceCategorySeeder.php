<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * A starter service catalogue (uz / ru). Idempotent: an existing code is
 * left exactly as the Super Admin last edited it, so it is safe to run on any
 * environment (`php artisan db:seed --class=ServiceCategorySeeder`).
 * `icon_key` names an icon bundled in the apps.
 */
class ServiceCategorySeeder extends Seeder
{
    /** code → [name_uz, name_ru, icon_key] in display order */
    public const CATEGORIES = [
        'carpet' => ['Gilam yuvish', 'Стирка ковров', 'carpet'],
        'blanket' => ['Adyol yuvish', 'Стирка одеял', 'blanket'],
        'mattress' => ['Matras tozalash', 'Чистка матрасов', 'mattress'],
        'sofa' => ['Yumshoq mebel tozalash', 'Химчистка мягкой мебели', 'sofa'],
        'curtain' => ['Parda yuvish', 'Стирка штор', 'curtain'],
        'disinfection' => ['Dezinfeksiya', 'Дезинфекция', 'disinfection'],
    ];

    public function run(): void
    {
        $position = 0;
        foreach (self::CATEGORIES as $code => [$nameUz, $nameRu, $icon]) {
            ServiceCategory::query()->firstOrCreate(['code' => $code], [
                'name_uz' => $nameUz, 'name_ru' => $nameRu, 'icon_key' => $icon, 'sort_order' => ++$position,
            ]);
        }
    }
}
