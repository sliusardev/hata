<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Exceptions\StorageSettingsException;
use Hata\Livewire\Admin\Settings\Concerns\InteractsWithMediaSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The media section of the site settings (the old shell, until `MediaSettingsPage` replaces it): optimization, upload
 * limits and where files are stored (this server or an S3-compatible service). The view
 * (`hata::admin.settings.sections.media`) holds the markup; what it shows beside the fields and its actions are
 * `InteractsWithMediaSettings`, shared with the page.
 *
 * Storage fields are stored only when changed, so an untouched one keeps following `.env`. A change to where existing
 * S3 files are looked up asks for confirmation first, and a changed connection is tested by the action that stores it.
 */
abstract class MediaSection extends SettingsSectionPage
{
    use InteractsWithMediaSettings;

    public static function key(): string
    {
        return 'media';
    }

    protected function mediaFormValue(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    protected function fields(): array
    {
        return ['media_optimize', 'media_max_side', 'media_quality', 'media_format', 'media_strip_exif', 'media_client_resize', 'media_keep_originals', 'media_max_image_mb', 'media_max_document_mb', ...UpdateSiteSettings::STORAGE_FIELDS];
    }

    protected function secretFields(): array
    {
        return ['media_s3_secret'];
    }

    protected function rules(): array
    {
        return [
            'values.media_optimize' => ['boolean'],
            'values.media_max_side' => ['required', Rule::in(self::MEDIA_MAX_SIDES)],
            'values.media_quality' => ['required', 'integer', 'between:50,100'],
            'values.media_format' => ['required', Rule::in(['webp', 'original'])],
            'values.media_strip_exif' => ['boolean'],
            'values.media_client_resize' => ['boolean'],
            'values.media_keep_originals' => ['boolean'],
            'values.media_storage' => ['required', Rule::in(['public', 's3'])],
            'values.media_s3_endpoint' => ['nullable', 'url:http,https', 'max:255'],
            'values.media_s3_region' => ['nullable', 'required_if:values.media_storage,s3', 'string', 'max:64'],
            'values.media_s3_bucket' => ['nullable', 'required_if:values.media_storage,s3', 'string', 'max:255'],
            'values.media_s3_key' => ['nullable', 'required_if:values.media_storage,s3', 'string', 'max:255'],
            'values.media_s3_secret' => [
                'nullable',
                Rule::requiredIf(fn (): bool => ($this->values['media_storage'] ?? null) === 's3' && blank(config('filesystems.disks.s3.secret'))),
                'string',
                'max:1000',
            ],
            'values.media_s3_path_style' => ['boolean'],
            'values.media_s3_public_url' => ['nullable', 'url:http,https', 'max:255'],
            'values.media_s3_prefix' => ['nullable', 'string', 'max:255'],
            'values.media_max_image_mb' => ['required', 'integer', 'between:1,512', $this->withinServerCap('hata.media.limits.image_mb')],
            'values.media_max_document_mb' => ['required', 'integer', 'between:1,512', $this->withinServerCap('hata.media.limits.document_mb')],
        ];
    }

    protected function load(): array
    {
        $maxSide = config('hata.media.optimize.max_side');

        return [
            'media_optimize' => (bool) config('hata.media.optimize.enabled'),
            'media_max_side' => is_int($maxSide) ? (string) $maxSide : 'none',
            'media_quality' => (string) config('hata.media.optimize.quality'),
            'media_format' => (string) config('hata.media.optimize.format'),
            'media_strip_exif' => (bool) config('hata.media.optimize.strip_exif'),
            'media_client_resize' => (bool) config('hata.media.optimize.client_resize'),
            'media_keep_originals' => (bool) config('hata.media.optimize.keep_originals'),
            'media_max_image_mb' => (string) config('hata.media.limits.image_mb'),
            'media_max_document_mb' => (string) config('hata.media.limits.document_mb'),
            'media_storage' => config('hata.media.disk') === 's3' ? 's3' : 'public',
            'media_s3_endpoint' => (string) config('filesystems.disks.s3.endpoint'),
            'media_s3_region' => (string) config('filesystems.disks.s3.region'),
            'media_s3_bucket' => (string) config('filesystems.disks.s3.bucket'),
            'media_s3_key' => (string) config('filesystems.disks.s3.key'),
            'media_s3_secret' => '',
            'media_s3_path_style' => (bool) config('filesystems.disks.s3.use_path_style_endpoint'),
            'media_s3_public_url' => (string) config('filesystems.disks.s3.url'),
            'media_s3_prefix' => (string) config('filesystems.disks.s3.root'),
        ];
    }

    protected function prepare(array $validated): array
    {
        foreach (['media_optimize', 'media_strip_exif', 'media_client_resize', 'media_keep_originals', 'media_s3_path_style'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = (bool) $validated[$field];
            }
        }

        if (array_key_exists('media_max_side', $validated)) {
            $validated['media_max_side'] = $validated['media_max_side'] === 'none' ? 0 : (int) $validated['media_max_side'];
        }

        foreach (['media_quality', 'media_max_image_mb', 'media_max_document_mb'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = (int) $validated[$field];
            }
        }

        foreach (['media_s3_public_url', 'media_s3_prefix'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = filled($validated[$field]) ? trim((string) $validated[$field], '/') : null;
            }
        }

        return parent::prepare($validated);
    }

    /**
     * Saving ends the private `HATA_MEDIA_DISK=local` mode (decision 52): the form loads it as "This server", so that
     * choice would look untouched; it is stored as `public` instead, which never runs the connection test.
     */
    protected function changed(): array
    {
        $changed = parent::changed();

        if (config('hata.media.disk') === 'local') {
            $changed = array_values(array_unique([...$changed, 'media_storage']));
        }

        return $changed;
    }

    protected function persist(array $changed): void
    {
        try {
            app(UpdateSiteSettings::class)->handle(Auth::user(), $changed);
        } catch (StorageSettingsException $exception) {
            throw ValidationException::withMessages(["values.{$exception->field}" => $exception->getMessage()]);
        }
    }

    /**
     * Asks for confirmation before a save that moves where existing s3 files are looked up.
     */
    protected function beforePersist(array $changed): bool
    {
        $moved = false;

        foreach (self::S3_LOCATION_FIELDS as $field) {
            $moved = $moved || trim((string) ($this->values[$field] ?? ''), '/') !== trim((string) ($this->saved[$field] ?? ''), '/');
        }

        return $this->confirmsS3Location($moved);
    }
}
