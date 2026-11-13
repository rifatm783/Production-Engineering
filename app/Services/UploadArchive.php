<?php

namespace App\Services;

use App\Models\Upload as Archived;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menyimpan salinan setiap file yang diunggah beserta siapa, kapan, dan
 * hasil pemrosesannya, agar dapat diperiksa ulang dari menu Berkas Unggahan.
 */
class UploadArchive
{
    public const DISK = 'local';

    public function store(UploadedFile $file, string $category, string $status, ?string $summary = null, ?string $reference = null, ?string $notes = null): Archived
    {
        $ext = mb_strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $path = $file->storeAs('uploads/'.$category.'/'.now()->format('Y/m'), Str::ulid().'.'.$ext, self::DISK);

        return Archived::create([
            'category' => $category,
            'status' => $status,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'path' => $path,
            'extension' => Str::limit($ext, 10, ''),
            'mime_type' => Str::limit((string) $file->getMimeType(), 120, ''),
            'size' => $file->getSize(),
            'checksum' => hash_file('sha256', $file->getRealPath()),
            'reference' => $reference,
            'summary' => $summary,
            'notes' => $notes,
            'user_id' => Auth::id(),
        ]);
    }

    /** Untuk perintah artisan (file berasal dari disk, bukan dari formulir). */
    public function storeLocalFile(string $sourcePath, string $category, string $status, ?string $summary = null, ?int $userId = null): Archived
    {
        $ext = mb_strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'bin');
        $path = 'uploads/'.$category.'/'.now()->format('Y/m').'/'.Str::ulid().'.'.$ext;
        Storage::disk(self::DISK)->put($path, file_get_contents($sourcePath));

        return Archived::create([
            'category' => $category,
            'status' => $status,
            'original_name' => basename($sourcePath),
            'path' => $path,
            'extension' => $ext,
            'mime_type' => mime_content_type($sourcePath) ?: null,
            'size' => filesize($sourcePath),
            'checksum' => hash_file('sha256', $sourcePath),
            'summary' => $summary,
            'user_id' => $userId,
        ]);
    }

    public static function errorSummary(array $errors, int $max = 10): string
    {
        $shown = array_slice($errors, 0, $max);
        $more = count($errors) - count($shown);

        return count($errors).' kesalahan: '.implode(' | ', $shown).($more > 0 ? " | … dan {$more} lainnya" : '');
    }
}
