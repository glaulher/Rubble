<?php

declare(strict_types=1);

namespace App\Api\Helpers;

use App\Api\Repositories\SolicitacaoCompraRepository;

class ImageStorageHelper
{
    public const MAX_PHOTOS = 10;
    public const MAX_PHOTO_SIZE = 512000; // 500 KB
    public const ALLOWED_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/pjpeg',
        'image/x-png',
        'image/jfif',
    ];
    public const ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Validate uploaded image files against max count, max size (500 KB), and allowed formats.
     *
     * @throws \InvalidArgumentException
     */
    public static function validatePhotos(array $files, int $existingCount = 0): void
    {
        if ($existingCount + count($files) > self::MAX_PHOTOS) {
            throw new \InvalidArgumentException('Máximo de ' . self::MAX_PHOTOS . ' fotos por registro.');
        }

        foreach ($files as $file) {
            $name = $file['name'] ?? 'foto';
            $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

            if ($error !== UPLOAD_ERR_OK) {
                if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                    throw new \InvalidArgumentException("A foto \"{$name}\" excede o limite de tamanho do servidor.");
                }
                throw new \InvalidArgumentException("Erro no upload da foto \"{$name}\".");
            }

            if (($file['size'] ?? 0) > self::MAX_PHOTO_SIZE) {
                throw new \InvalidArgumentException("A foto \"{$name}\" excede o limite de 500 KB.");
            }

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $type = strtolower($file['type'] ?? '');

            $isAllowedExt = in_array($ext, self::ALLOWED_EXTS, true);
            $isAllowedType = in_array($type, self::ALLOWED_TYPES, true);

            if (!$isAllowedExt && !$isAllowedType) {
                throw new \InvalidArgumentException("O tipo de arquivo \"{$name}\" é inválido. Formatos aceitos: JPG, PNG, WEBP.");
            }
        }
    }

    /**
     * Save validated image files into IMAGE/ (or custom directory) with a sanitized prefix.
     *
     * @return string[] Full paths of saved files
     */
    public static function savePhotos(string $prefix, array $files, ?string $targetDir = null, bool $allowFallback = false): array
    {
        $imageDir = $targetDir ?: SolicitacaoCompraRepository::IMAGE_DIR;
        if (!is_dir($imageDir)) {
            @mkdir($imageDir, 0775, true);
        }

        if ((!is_dir($imageDir) || !is_writable($imageDir)) && $allowFallback) {
            $imageDir = sys_get_temp_dir() . '/rubble_images';
            if (!is_dir($imageDir)) {
                @mkdir($imageDir, 0775, true);
            }
            if (!is_dir($imageDir) || !is_writable($imageDir)) {
                $imageDir = sys_get_temp_dir();
            }
        }

        if (!is_dir($imageDir) || !is_writable($imageDir)) {
            throw new \RuntimeException('Diretório de imagens sem permissão de escrita.');
        }

        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix);
        $saved = [];

        foreach ($files as $file) {
            $origName = $file['name'] ?? 'foto.jpg';
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTS, true)) {
                $ext = 'jpg';
            }
            $cleanBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
            $filename = $safePrefix . '_' . time() . '_' . uniqid() . ($cleanBase !== '' ? '_' . $cleanBase : '') . '.' . $ext;
            $dest = rtrim($imageDir, '/\\') . '/' . $filename;

            $success = false;
            $tmpPath = $file['tmp_name'] ?? '';

            if ($tmpPath !== '' && is_uploaded_file($tmpPath)) {
                $success = @move_uploaded_file($tmpPath, $dest);
            } elseif ($tmpPath !== '' && file_exists($tmpPath)) {
                $success = @copy($tmpPath, $dest);
            }

            if ($success && file_exists($dest)) {
                $saved[] = $dest;
            } elseif ($allowFallback && $tmpPath !== '' && file_exists($tmpPath)) {
                $saved[] = $tmpPath;
            } else {
                throw new \RuntimeException("Falha ao salvar a foto {$origName}.");
            }
        }

        return $saved;
    }

    /**
     * Normalize PHP's $_FILES[$fieldName] into a flat list of file arrays.
     */
    public static function extractUploadedFiles(string $fieldName): array
    {
        $files = $_FILES[$fieldName] ?? [];
        if (empty($files) || empty($files['name'])) {
            return [];
        }

        $result = [];
        if (is_array($files['name'])) {
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $result[] = [
                    'name' => $files['name'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'size' => $files['size'][$i],
                    'type' => $files['type'][$i],
                    'error' => $files['error'][$i],
                ];
            }
        } elseif (($files['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result[] = [
                'name' => $files['name'],
                'tmp_name' => $files['tmp_name'],
                'size' => $files['size'],
                'type' => $files['type'],
                'error' => $files['error'],
            ];
        }

        return $result;
    }

    public static function getMimeTypeForPath(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
