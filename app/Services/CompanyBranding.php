<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The company's own branding and issuer details -- name, postal address,
 * registration/tax number, contact email and logo -- edited on the admin
 * Settings page (Company / Branding) and printed on the buyer's payment
 * receipt. Stored as ordinary rows in `settings`, like the margin.
 *
 * The logo is a PNG/JPEG/WebP file on the public disk under branding/
 * (never SVG: an SVG can carry script). Only its path is stored in the
 * setting; replacing or removing it deletes the old file.
 */
class CompanyBranding
{
    public const DISK = 'public';

    public const DIRECTORY = 'branding';

    /** Upload validation for the logo -- shared by the Settings screen and its tests. */
    public const LOGO_RULES = ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'];

    /**
     * The trading name: the setting, or the app's own name until one is set.
     */
    public function name(): string
    {
        $name = trim((string) Setting::get('company_name', ''));

        return $name !== '' ? $name : (string) __('app.name');
    }

    public function address(): ?string
    {
        return $this->optional('company_address');
    }

    public function registrationNumber(): ?string
    {
        return $this->optional('company_registration_number');
    }

    public function contactEmail(): ?string
    {
        return $this->optional('company_contact_email');
    }

    /**
     * Saves the text details. Empty optional fields are stored as '' and
     * read back as null.
     */
    public function saveDetails(string $name, ?string $address, ?string $registrationNumber, ?string $contactEmail): void
    {
        Setting::set('company_name', trim($name));
        Setting::set('company_address', trim((string) $address));
        Setting::set('company_registration_number', trim((string) $registrationNumber));
        Setting::set('company_contact_email', trim((string) $contactEmail));
    }

    /**
     * The logo's path on the public disk, or null when there is none (or
     * its file has gone missing).
     */
    public function logoPath(): ?string
    {
        $path = $this->optional('company_logo_path');

        return $path !== null && Storage::disk(self::DISK)->exists($path) ? $path : null;
    }

    public function logoUrl(): ?string
    {
        $path = $this->logoPath();

        return $path === null ? null : Storage::disk(self::DISK)->url($path);
    }

    /**
     * The logo inlined as a data: URI, for the PDF -- dompdf then never has
     * to fetch a URL or read outside its own directory.
     */
    public function logoDataUri(): ?string
    {
        $path = $this->logoPath();

        if ($path === null) {
            return null;
        }

        $disk = Storage::disk(self::DISK);

        return 'data:'.$disk->mimeType($path).';base64,'.base64_encode((string) $disk->get($path));
    }

    /**
     * Stores a new logo (already validated against LOGO_RULES) and deletes
     * the one it replaces.
     */
    public function replaceLogo(UploadedFile $file): string
    {
        $old = $this->optional('company_logo_path');
        $path = $file->store(self::DIRECTORY, self::DISK);

        Setting::set('company_logo_path', $path);

        if ($old !== null && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        return $path;
    }

    public function removeLogo(): void
    {
        $old = $this->optional('company_logo_path');

        Setting::set('company_logo_path', '');

        if ($old !== null) {
            Storage::disk(self::DISK)->delete($old);
        }
    }

    private function optional(string $key): ?string
    {
        $value = trim((string) Setting::get($key, ''));

        return $value !== '' ? $value : null;
    }
}
