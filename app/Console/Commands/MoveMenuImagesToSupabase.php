<?php

namespace App\Console\Commands;

use App\Models\Menu;
use App\Services\SupabaseMenuImageStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MoveMenuImagesToSupabase extends Command
{
    protected $signature = 'menus:move-images-to-supabase {--dry-run : List local menu images without uploading them}';

    protected $description = 'Move existing local menu images to Supabase Storage';

    public function handle(SupabaseMenuImageStorage $imageStorage): int
    {
        $disk = Storage::disk('public');
        $menus = Menu::query()->whereNotNull('image_url')->orderBy('id')->get();
        $localMenus = $menus->filter(
            fn (Menu $menu): bool => ! Str::startsWith((string) $menu->image_url, ['http://', 'https://']),
        );

        if ($localMenus->isEmpty()) {
            $this->info('Tidak ada foto menu lokal yang perlu dipindahkan.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("{$localMenus->count()} foto menu lokal akan dipindahkan.");

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($localMenus as $menu) {
            $path = (string) $menu->image_url;

            if (! str_starts_with($path, 'menus/')) {
                $this->warn("Lewati menu {$menu->id}: path foto tidak dikenal ({$path}).");
                $failed = true;

                continue;
            }

            if (! $disk->exists($path)) {
                $this->error("File foto untuk menu {$menu->id} tidak ditemukan: {$path}");
                $failed = true;

                continue;
            }

            $mimeType = $disk->mimeType($path);
            $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));

            if (! is_string($mimeType) || ! str_starts_with($mimeType, 'image/')
                || ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $this->error("Format foto untuk menu {$menu->id} tidak dikenali: {$path}");
                $failed = true;

                continue;
            }

            $remoteUrl = $imageStorage->uploadContents($disk->get($path), $mimeType, $extension);
            $menu->image_url = $remoteUrl;
            $menu->save();
            $disk->delete($path);

            $this->info("Foto menu {$menu->id} berhasil dipindahkan.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
