<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class SupabaseMenuImageStorage
{
    public function upload(UploadedFile $image): string
    {
        $mimeType = $image->getMimeType();
        $extension = $image->guessExtension();

        if (! is_string($mimeType) || ! is_string($extension)) {
            throw new RuntimeException('Format foto menu tidak dapat dikenali.');
        }

        return $this->uploadContents($image->getContent(), $mimeType, $extension);
    }

    public function uploadContents(string $contents, string $mimeType, string $extension): string
    {
        $path = 'menus/'.Str::uuid().'.'.Str::lower($extension);

        $this->request()
            ->withHeaders([
                'Content-Type' => $mimeType,
                'cache-control' => 'max-age=3600',
                'x-upsert' => 'false',
            ])
            ->withBody($contents, $mimeType)
            ->post($this->objectUrl($path))
            ->throw();

        return $this->publicUrl($path);
    }

    public function delete(string $imageUrl): void
    {
        $parsedUrl = parse_url($imageUrl);
        $projectHost = parse_url((string) config('supabase.url'), PHP_URL_HOST);
        $path = $parsedUrl['path'] ?? '';
        $publicPrefix = '/storage/v1/object/public/'.rawurlencode($this->bucket()).'/';

        if ($projectHost === null || ($parsedUrl['host'] ?? null) !== $projectHost || ! str_starts_with($path, $publicPrefix)) {
            return;
        }

        $objectPath = rawurldecode(substr($path, strlen($publicPrefix)));
        if (! str_starts_with($objectPath, 'menus/')) {
            return;
        }

        $this->request()
            ->post($this->projectUrl().'/storage/v1/object/'.rawurlencode($this->bucket()), [
                'prefixes' => [$objectPath],
            ])
            ->throw();
    }

    private function request(): PendingRequest
    {
        $secretKey = config('supabase.secret_key');
        if (! is_string($secretKey) || $secretKey === '') {
            throw new RuntimeException('SUPABASE_SECRET_KEY belum dikonfigurasi.');
        }

        return Http::acceptJson()
            ->withHeaders([
                'apikey' => $secretKey,
                'Authorization' => 'Bearer '.$secretKey,
            ]);
    }

    private function objectUrl(string $path): string
    {
        return $this->projectUrl().'/storage/v1/object/'.rawurlencode($this->bucket()).'/'.$this->encodePath($path);
    }

    private function publicUrl(string $path): string
    {
        return $this->projectUrl().'/storage/v1/object/public/'.rawurlencode($this->bucket()).'/'.$this->encodePath($path);
    }

    private function projectUrl(): string
    {
        $url = config('supabase.url');
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('SUPABASE_URL belum dikonfigurasi dengan URL project yang valid.');
        }

        return rtrim($url, '/');
    }

    private function bucket(): string
    {
        $bucket = config('supabase.storage_bucket');
        if (! is_string($bucket) || $bucket === '') {
            throw new RuntimeException('SUPABASE_STORAGE_BUCKET belum dikonfigurasi.');
        }

        return $bucket;
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
