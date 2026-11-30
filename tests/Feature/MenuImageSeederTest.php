<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Services\MenuImageService;
use Database\Seeders\MenuImageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MenuImageSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $sourceDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceDirectory = sys_get_temp_dir().'/menu-seeder-'.Str::uuid();
        File::ensureDirectoryExists($this->sourceDirectory);

        config()->set('menu.seed_image_path', $this->sourceDirectory);

        Storage::fake(MenuImageService::DISK);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sourceDirectory);

        parent::tearDown();
    }

    public function test_it_copies_menu_image_and_thumbnail_into_private_storage(): void
    {
        $menu = $this->makeMenu('Jagung Bakar');
        File::put($this->sourceDirectory.'/jagung-bakar.webp', 'full-image');
        File::put($this->sourceDirectory.'/jagung-bakar-thumb.webp', 'thumb-image');

        $this->seed(MenuImageSeeder::class);

        $menu->refresh();

        $this->assertSame('menus/seed-jagung-bakar.webp', $menu->image_path);
        $this->assertSame('menus/seed-jagung-bakar-thumb.webp', $menu->thumb_path);
        Storage::disk(MenuImageService::DISK)->assertExists($menu->image_path);
        Storage::disk(MenuImageService::DISK)->assertExists($menu->thumb_path);
    }

    public function test_it_uses_full_image_when_thumbnail_file_is_missing(): void
    {
        $menu = $this->makeMenu('Jagung Bakar');
        File::put($this->sourceDirectory.'/jagung-bakar.webp', 'full-image');

        $this->seed(MenuImageSeeder::class);

        $menu->refresh();

        $this->assertSame('menus/seed-jagung-bakar.webp', $menu->image_path);
        $this->assertSame($menu->image_path, $menu->thumb_path);
        Storage::disk(MenuImageService::DISK)->assertExists($menu->image_path);
    }

    public function test_it_does_not_overwrite_an_uploaded_menu_image(): void
    {
        $menu = $this->makeMenu('Jagung Bakar');
        $menu->update([
            'image_path' => 'menus/custom.webp',
            'thumb_path' => 'menus/custom-thumb.webp',
        ]);

        File::put($this->sourceDirectory.'/jagung-bakar.webp', 'full-image');
        File::put($this->sourceDirectory.'/jagung-bakar-thumb.webp', 'thumb-image');

        $this->seed(MenuImageSeeder::class);

        $menu->refresh();

        $this->assertSame('menus/custom.webp', $menu->image_path);
        $this->assertSame('menus/custom-thumb.webp', $menu->thumb_path);
        Storage::disk(MenuImageService::DISK)->assertMissing('menus/seed-jagung-bakar.webp');
    }

    private function makeMenu(string $name): Menu
    {
        return Menu::create([
            'name' => $name,
            'description' => 'Menu contoh '.$name,
            'category' => Menu::CATEGORY_MAKANAN,
            'is_active' => true,
        ]);
    }
}
