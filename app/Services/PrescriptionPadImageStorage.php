<?php

namespace App\Services;

use App\Models\PrescriptionPad;
use Illuminate\Support\Facades\Storage;

/**
 * Logos and signatures of prescription pads, on the private disk. They are never served by URL: pages that show a
 * pad (the settings preview and the printed prescription) embed the image in the page itself, so printing works
 * without extra requests and nobody can fetch a doctor's signature on its own.
 */
class PrescriptionPadImageStorage extends PhotoStorage
{
    public const DIRECTORY = PrescriptionPad::IMAGE_DIRECTORY;

    /**
     * Image types that may be embedded. The stored file must still be one of them when it is read back.
     */
    private const EMBEDDABLE_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    /**
     * Smaller than profile photos, because each image is embedded in every printed page.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:min_width=32,min_height=32,max_width=3000,max_height=3000'];
    }

    /**
     * The stored image as a data: URI for embedding, or null when there is none or it is not an allowed image type.
     */
    public function dataUri(?string $path): ?string
    {
        $disk = Storage::disk(self::DISK);

        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        $mimeType = $disk->mimeType($path);

        if (! in_array($mimeType, self::EMBEDDABLE_TYPES, true)) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode((string) $disk->get($path));
    }
}
