<?php

/**
 * The Roleplay page's PipVision gallery: what PipVision captured in game (core_visual_context), locked captures first.
 *
 * Each row is shaped for the page: place, subject, time, service, description, the locked ("keep as the look of this
 * place") and active ("use in prompts") flags, and the picture's address below the application root (the media object of
 * a native capture, or the legacy file under data/pictures/gallery). A native capture's description is the game's own
 * observation and cannot be edited here, only its flags; deleting removes the row and a legacy picture file, never shared
 * native media. Same rules as the legacy ui/pipvision_gallery.php.
 */
declare(strict_types=1);

namespace Synth\Managers\VisualContext;

use InvalidArgumentException;
use Synth\Core\Entities\System\VisualContext;

final class PipVisionGallery
{
    public const LIMIT = 500;
    public const MAX_DESCRIPTION_CHARS = 12000;
    private const NATIVE_SCHEMA = 'synth.visual_context.capture.v2';

    public function __construct(private readonly string $root)
    {
    }

    /** The gallery, locked first, newest first. @return list<array<string, mixed>> */
    public function items(): array
    {
        return array_map(static function (array $row): array {
            $metadata = json_decode((string) ($row['metadata'] ?? '{}'), true);
            $media = (string) ($row['media_id'] ?? '');
            $path = str_replace('\\', '/', (string) ($row['image_path'] ?? ''));
            $image = null;
            if (preg_match('#^media/[a-f0-9]{64}$#D', $media) === 1) {
                $image = 'media.php/' . $media;
            } elseif (preg_match('#^data/pictures/gallery/[A-Za-z0-9_./-]+$#D', $path) === 1 && !in_array('..', explode('/', $path), true)) {
                $image = $path;
            }
            $flag = static fn (mixed $value): bool => $value === true || $value === 't' || $value === 1 || $value === '1';

            return [
                'id' => (int) $row['id'],
                'subject_type' => (string) ($row['subject_type'] ?? ''),
                'subject_name' => (string) ($row['subject_name'] ?? ''),
                'location_name' => (string) ($row['location_name'] ?? ''),
                'worldspace_name' => (string) ($row['worldspace_name'] ?? ''),
                'captured_at' => (string) ($row['captured_at'] ?? ''),
                'provider' => (string) ($row['provider'] ?? ''),
                'model' => (string) ($row['model'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'locked' => $flag($row['locked'] ?? false),
                'active' => $flag($row['active'] ?? false),
                'user_edited' => $flag($row['user_edited'] ?? false),
                'native' => is_array($metadata) && ($metadata['schema'] ?? '') === self::NATIVE_SCHEMA,
                'image' => $image,
            ];
        }, VisualContext::galleryRows(self::LIMIT));
    }

    /**
     * Changes a capture's description (legacy captures only) and its locked and active flags. False when it does not exist.
     *
     * @param array<string, mixed> $changes description (text), locked and active (booleans); others are refused.
     * @throws InvalidArgumentException When a value is invalid, or the description of a native capture is sent.
     */
    public function edit(int $id, array $changes): bool
    {
        if (array_diff(array_keys($changes), ['description', 'locked', 'active']) !== [] || $changes === []) {
            throw new InvalidArgumentException('Send description, locked or active.');
        }
        foreach (['locked', 'active'] as $flag) {
            if (array_key_exists($flag, $changes) && !is_bool($changes[$flag])) {
                throw new InvalidArgumentException($flag . ' must be true or false.');
            }
        }
        if (!VisualContext::exists($id)) {
            return false;
        }
        $description = null;
        if (array_key_exists('description', $changes)) {
            $metadata = json_decode((string) (VisualContext::metadataJson($id) ?? '{}'), true);
            if (is_array($metadata) && ($metadata['schema'] ?? '') === self::NATIVE_SCHEMA) {
                throw new InvalidArgumentException('This description is the game\'s own observation and cannot be edited; change its flags only.');
            }
            if (!is_string($changes['description']) || mb_strlen($changes['description']) > self::MAX_DESCRIPTION_CHARS) {
                throw new InvalidArgumentException('description must be text of at most ' . self::MAX_DESCRIPTION_CHARS . ' characters.');
            }
            $description = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $changes['description']) ?? '');
        }
        if (!VisualContext::editGallery($id, $description, $changes['locked'] ?? null, $changes['active'] ?? null)) {
            throw new \RuntimeException('The capture could not be changed.');
        }

        return true;
    }

    /** Deletes a capture and its legacy picture file. False when it does not exist. */
    public function delete(int $id): bool
    {
        if (!VisualContext::exists($id)) {
            return false;
        }
        $relative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) (VisualContext::imagePath($id) ?? ''));
        if (!VisualContext::deleteRow($id)) {
            throw new \RuntimeException('The capture could not be deleted.');
        }
        $galleryRoot = realpath($this->root . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'pictures' . DIRECTORY_SEPARATOR . 'gallery');
        $candidate = $relative === '' ? false : realpath($this->root . DIRECTORY_SEPARATOR . $relative);
        if ($galleryRoot !== false && $candidate !== false && str_starts_with($candidate, $galleryRoot . DIRECTORY_SEPARATOR)) {
            @unlink($candidate);
        }

        return true;
    }
}
