<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PublicImageStore
{
    public function exists(mixed $path): bool
    {
        $relativePath = $this->relativePath($path);

        return $relativePath !== null && Storage::disk('public')->exists($relativePath);
    }

    public function uploadedImageExists(mixed $path): bool
    {
        return $this->exists($path);
    }

    public function put(string $path, string $contents): bool
    {
        $relativePath = $this->relativePath($path);

        return $relativePath !== null && Storage::disk('public')->put($relativePath, $contents);
    }

    public function delete(string $path): bool
    {
        $relativePath = $this->relativePath($path);

        return $relativePath !== null && Storage::disk('public')->delete($relativePath);
    }

    public function store(UploadedFile $file, string $directory, string $name): string|false
    {
        if ($this->relativePath($directory.'/'.$name) === null) {
            return false;
        }

        return $file->storePubliclyAs($directory, $name, 'public');
    }

    private function relativePath(mixed $path): ?string
    {
        if (! is_string($path) || $path === '' || str_contains($path, "\0")) {
            return null;
        }

        $normalizedPath = str_replace('\\', '/', $path);

        if (str_starts_with($normalizedPath, '/')) {
            return null;
        }

        foreach (explode('/', $normalizedPath) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $normalizedPath;
    }
}
