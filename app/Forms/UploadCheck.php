<?php

namespace App\Forms;

use Illuminate\Http\UploadedFile;

/**
 * Content checks for a visitor's file. The extension must be one the field
 * accepts and the bytes must match it: a script renamed to .pdf is refused.
 */
class UploadCheck
{
    /** A message for the visitor, or null when the file may be stored. */
    public static function problem(array $field, UploadedFile $file): ?string
    {
        $types = FormSchema::acceptedTypes($field);
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if (! isset($types[$extension]) || $path === false) {
            return 'This kind of file is not accepted here.';
        }

        $detected = self::detectedType($path);
        if (! in_array($detected, $types[$extension], true)) {
            return 'This file does not look like a .'.$extension.' file. Choose another file.';
        }

        if (self::looksExecutable($path)) {
            return 'This file contains content that is not allowed.';
        }

        if (str_starts_with($detected, 'image/') && @getimagesize($path) === false) {
            return 'This image could not be read. Choose another file.';
        }

        return null;
    }

    public static function detectedType(string $path): string
    {
        return (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    }

    /** Markup or code near the start of a file is refused, whatever the extension says. */
    public static function looksExecutable(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        return (bool) preg_match('/<\?php|<\?=|<script\b|<html\b|<svg\b|<!doctype html|<iframe\b/i', $head);
    }

    /** A file name that is safe to show and to send in a download header. */
    public static function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1f\x7f\/\\\\"]+/u', '', $name) ?: 'file';

        return mb_substr($name, 0, 180);
    }
}
