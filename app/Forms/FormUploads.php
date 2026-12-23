<?php

namespace App\Forms;

use App\Models\SubmissionFile;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Visitors' files. They are written under a random private name before the
 * response is saved and removed again if saving fails, so no stored response
 * points at a missing file and no file is left without a response.
 */
class FormUploads
{
    public static function directory(Workspace|int $workspace): string
    {
        return 'workspaces/'.($workspace instanceof Workspace ? $workspace->getKey() : $workspace).'/form-uploads';
    }

    public static function usedBytes(Workspace $workspace): int
    {
        return (int) SubmissionFile::query()->where('workspace_id', $workspace->getKey())->sum('size');
    }

    public static function quotaBytes(): int
    {
        return 1024 * 1024 * (int) config('formkit.uploads.workspace_quota_megabytes');
    }

    /**
     * Refuse new files once the workspace's form files reach the quota.
     *
     * @throws ValidationException
     */
    public static function checkQuota(Workspace $workspace, array $answers): void
    {
        $incoming = 0;
        $keys = [];
        foreach ($answers as $key => $value) {
            if ($value instanceof UploadedFile) {
                $incoming += (int) $value->getSize();
                $keys[] = $key;
            }
        }
        if ($keys && self::usedBytes($workspace) + $incoming > self::quotaBytes()) {
            throw ValidationException::withMessages(array_fill_keys($keys, 'This form cannot take files right now. Send it without the file, or contact the organisation another way.'));
        }
    }

    /**
     * Write the uploaded files to private storage.
     *
     * @return array{0: array<string, mixed>, 1: list<array>} answers with file details
     *                                                        in place of the uploads, and the file rows to insert
     */
    public static function stash(Workspace $workspace, array $answers): array
    {
        $rows = [];
        try {
            foreach ($answers as $key => $value) {
                if (! $value instanceof UploadedFile) {
                    continue;
                }
                $path = self::directory($workspace).'/'.Str::uuid()->toString();
                if (Storage::disk('local')->putFileAs(dirname($path), $value, basename($path)) === false) {
                    throw new \RuntimeException('A form file could not be written.');
                }
                $name = UploadCheck::safeName($value->getClientOriginalName());
                $type = UploadCheck::detectedType($value->getRealPath());
                $rows[] = [
                    'workspace_id' => $workspace->getKey(),
                    'field_key' => $key,
                    'disk_path' => $path,
                    'original_name' => $name,
                    'mime_type' => $type,
                    'size' => (int) $value->getSize(),
                    'sha256' => hash_file('sha256', $value->getRealPath()),
                ];
                $answers[$key] = ['name' => $name, 'size' => (int) $value->getSize(), 'type' => $type];
            }
        } catch (\Throwable $e) {
            self::discard($rows);
            throw $e;
        }

        return [$answers, $rows];
    }

    /** @param  iterable<array{disk_path: string}|SubmissionFile>  $files */
    public static function discard(iterable $files): void
    {
        $paths = [];
        foreach ($files as $file) {
            $paths[] = is_array($file) ? $file['disk_path'] : $file->disk_path;
        }
        if ($paths) {
            Storage::disk('local')->delete($paths);
        }
    }
}
