<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Services\MenuImageService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MenuImageSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Salin foto menu dari database/seeders/images/menus ke storage privat.
     *
     * Nama file: {slug menu}.webp dan opsional {slug menu}-thumb.webp.
     * Contoh: jagung-bakar.webp, jagung-bakar-thumb.webp.
     */
    public function run(): void
    {
        $sourceDirectory = (string) config('menu.seed_image_path', database_path('seeders/images/menus'));

        if (! File::isDirectory($sourceDirectory)) {
            $this->command?->info('Folder foto menu seeder tidak ditemukan; dilewati.');

            return;
        }

        $disk = Storage::disk(MenuImageService::DISK);
        $seeded = 0;

        foreach (Menu::query()->orderBy('name')->get() as $menu) {
            if ($menu->image_path) {
                continue;
            }

            $slug = Str::slug($menu->name);
            $sourceImage = $sourceDirectory.'/'.$slug.'.webp';

            if (! File::exists($sourceImage)) {
                continue;
            }

            $targetImage = 'menus/seed-'.$slug.'.webp';

            if (! $disk->exists($targetImage) && ! $disk->put($targetImage, File::get($sourceImage))) {
                continue;
            }

            $sourceThumb = $sourceDirectory.'/'.$slug.'-thumb.webp';
            $targetThumb = 'menus/seed-'.$slug.'-thumb.webp';

            if (File::exists($sourceThumb) && ! $disk->exists($targetThumb)) {
                $disk->put($targetThumb, File::get($sourceThumb));
            }

            $menu->update([
                'image_path' => $targetImage,
                'thumb_path' => File::exists($sourceThumb) ? $targetThumb : $targetImage,
            ]);

            $seeded++;
        }

        $this->command?->info($seeded > 0
            ? 'Foto menu berhasil di-seed: '.$seeded.'.'
            : 'Tidak ada foto menu untuk di-seed.');
    }
}
