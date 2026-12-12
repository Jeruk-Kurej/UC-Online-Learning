<?php

namespace App\Models;

use App\Casts\CleanText;
use App\Support\GoogleDrive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Class User
 *
 * @mixin Model
 * @mixin Builder
 *
 * ── Database columns ──────────────────────────────────────────
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property string|null $google_id
 * @property string $role
 * @property Carbon|null $email_verified_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $slug
 * @property string|null $prefix_title
 * @property string|null $suffix_title
 * @property string|null $personal_email
 * @property string|null $phone_number
 * @property string|null $mobile_number
 * @property string|null $whatsapp
 * @property string|null $linkedin
 * @property string|null $current_status
 * @property string|null $nis
 * @property string|null $year_of_enrollment
 * @property string|null $graduate_year
 * @property string|null $major
 * @property string|null $testimony
 * @property string|null $profile_photo_url
 * @property string|null $activities_doc_url
 * @property string|null $expertise_certification_url
 * @property bool $is_visible
 * @property bool $is_featured
 * @property bool $is_featured_testimony
 * @property string|null $student_status
 * @property string|null $ai_sentiment
 * @property float|null $ai_score
 * @property string|null $ai_rejection_reason
 * @property Carbon|null $submitted_at
 *
 * ── Computed / Accessor properties ────────────────────────────
 * @property-read string                     $full_titled_name
 * @property-read string                     $display_status
 * @property-read array                      $activity_files
 * @property-read string                     $initials
 * @property-read bool                       $has_profile_photo
 * @property-read string|null                $profile_photo_thumb_url
 * @property-read string|null                $profile_photo_mini_url
 * @property-read string                     $role_label
 * @property-read string                     $directory_view
 * @property-read array                      $activity_gallery_urls
 * @property-read array                      $certification_files
 *
 * ── Relationships ──────────────────────────────────────────────
 * @property-read Collection<int, Business>  $businesses
 * @property-read int|null                   $businesses_count
 * @property-read Collection<int, Company>   $companies
 * @property-read Collection<int, Skill>     $skills
 * @property-read Collection<int, Business>  $memberOfBusinesses
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, \App\Traits\HasImage, \App\Traits\HasSlug, \App\Traits\HasInitial, \App\Traits\HasWhatsAppLink, \App\Traits\OrdersNewestFirst;

    // --- Account roles and career focus values ---

    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    public const CAREER_ENTREPRENEUR = 'entrepreneur';

    public const CAREER_INTRAPRENEUR = 'intrapreneur';

    protected $fillable = [
        // --- System ---
        'email',
        'password',
        'google_id',
        'role',
        'email_verified_at',

        // --- CSV: Identity ---
        'submitted_at',
        'prefix_title',
        'name',
        'suffix_title',
        'personal_email',

        // --- CSV: Contact ---
        'phone_number',
        'mobile_number',
        'whatsapp',
        'linkedin',

        // --- CSV: Academic ---
        'current_status',
        'nis',
        'year_of_enrollment',
        'graduate_year',
        'major',

        // --- CSV: Profile extras ---
        'testimony',

        'profile_photo_url',
        'activities_doc_url',
        'expertise_certification_url',

        // --- Platform management ---
        'is_visible',
        'is_featured',
        'is_featured_testimony',
        'student_status',
        'show_contact_details',

        // --- AI Analysis ---
        'ai_sentiment',
        'ai_score',
        'ai_rejection_reason',
        'activities_caption',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Matches the column default, so a person created in this request already counts as visible before it is read back.
     */
    protected $attributes = [
        'is_visible' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'submitted_at' => 'datetime',
            'testimony' => CleanText::class,
            'password' => 'hashed',
            'is_visible' => 'boolean',
            'is_featured' => 'boolean',
            'is_featured_testimony' => 'boolean',
            'show_contact_details' => 'boolean',
        ];
    }

    // --- Accessors ---

    public function getProfilePhotoUrlAttribute($value)
    {
        return $this->resolveImage($value, 'profile');
    }

    public function getActivitiesDocUrlAttribute($value)
    {
        if (empty($value)) {
            return [];
        }
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        return array_filter(array_map('trim', preg_split('/[;,]+/', $value)));
    }

    public function setActivitiesDocUrlAttribute($value)
    {
        $this->attributes['activities_doc_url'] = is_array($value) ? json_encode(array_values($value)) : $value;
    }

    public function getActivityFilesAttribute(): array
    {
        return array_map(fn (string $url) => $this->describeUploadedFile($url), array_values($this->activities_doc_url));
    }

    public function getEditableCertificationFilesAttribute(): array
    {
        return array_map(fn (string $url) => $this->describeUploadedFile($url), $this->certification_urls);
    }

    // --- A stored file as the upload lists of the profile forms show it: its address, an image preview when there is one, and its name ---

    private function describeUploadedFile(string $url): array
    {
        $name = basename(parse_url($url, PHP_URL_PATH) ?? $url);
        $previewUrl = null;

        if (GoogleDrive::isDriveUrl($url)) {
            $id = GoogleDrive::fileId($url);
            $previewUrl = $id ? GoogleDrive::thumbnailUrl($id, 'w400') : null;
        } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $previewUrl = $url;
        }

        return ['url' => $url, 'previewUrl' => $previewUrl, 'name' => $name];
    }

    public function getInitialsAttribute(): string
    {
        return strtoupper(substr($this->name, 0, 1)).strtoupper(substr(explode(' ', $this->name)[1] ?? '', 0, 1));
    }

    public function getHasProfilePhotoAttribute(): bool
    {
        return $this->isRealImage($this->profile_photo_url);
    }

    public function getProfilePhotoThumbUrlAttribute(): ?string
    {
        return storage_image_url($this->profile_photo_url, ['width' => 300, 'height' => 300, 'crop' => 'thumb', 'quality' => 'auto', 'fetch_format' => 'auto']);
    }

    public function getProfilePhotoMiniUrlAttribute(): ?string
    {
        return storage_image_url($this->profile_photo_url, ['width' => 150, 'height' => 150, 'crop' => 'thumb']);
    }

    /**
     * The address to write to: the personal email when the person gave one, otherwise the login email.
     */
    public function getContactEmailAttribute(): string
    {
        return $this->personal_email ?: (string) $this->email;
    }

    public function getLinkedinUrlAttribute(): ?string
    {
        if (! $this->linkedin) {
            return null;
        }

        return str_starts_with($this->linkedin, 'http') ? $this->linkedin : 'https://linkedin.com/in/'.$this->linkedin;
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role ?? '') {
            self::ROLE_ADMIN => 'Administrator',
            'alumni' => 'UCO Alumni',
            'student' => 'UCO Student',
            default => ucfirst($this->role ?? 'Member'),
        };
    }

    public function getDirectoryViewAttribute(): string
    {
        return match (true) {
            $this->isIntrapreneur() => self::CAREER_INTRAPRENEUR,
            $this->isEntrepreneur() => self::CAREER_ENTREPRENEUR,
            $this->companies->isNotEmpty() => self::CAREER_INTRAPRENEUR,
            default => self::CAREER_ENTREPRENEUR,
        };
    }

    public function getActivityGalleryUrlsAttribute(): array
    {
        return collect($this->activities_doc_url)->map(function ($url) {
            $id = GoogleDrive::isDriveUrl($url) ? GoogleDrive::fileId($url) : null;

            return $id ? GoogleDrive::viewUrl($id) : $url;
        })->values()->all();
    }

    /**
     * Certificate addresses, stored as one text separated by ";" (the import writes commas too).
     */
    public function getCertificationUrlsAttribute(): array
    {
        if (! $this->expertise_certification_url) {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[;,]+/', $this->expertise_certification_url))));
    }

    public function getCertificationFilesAttribute(): array
    {
        return array_map(fn (string $url) => $this->describeCertificationFile($url), $this->certification_urls);
    }

    // --- How a certification link is previewed: Drive and PDF files as documents, Cloudinary PDFs as their JPG rendering ---

    private function describeCertificationFile(string $url): array
    {
        $file = ['originalUrl' => $url, 'previewUrl' => $url, 'isPdf' => false, 'isImage' => false, 'isGoogleDrive' => false, 'driveId' => null];

        if (GoogleDrive::isDriveUrl($url)) {
            $file['isGoogleDrive'] = true;
            if ($id = GoogleDrive::fileId($url)) {
                $file['driveId'] = $id;
                $file['previewUrl'] = GoogleDrive::previewUrl($id);
            }
            $file['isPdf'] = true;

            return $file;
        }

        $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($extension === 'pdf') {
            $file['isPdf'] = true;
        } elseif (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $file['isImage'] = true;
        } elseif (str_contains(strtolower($url), '.pdf')) {
            $file['isPdf'] = true;
        } else {
            $file['isImage'] = true;
        }

        if ($file['isPdf'] && str_contains($url, 'cloudinary.com')) {
            $file['isPdf'] = false;
            $file['isImage'] = true;
            $file['previewUrl'] = preg_replace('/\.pdf$/i', '.jpg', $url);
        }

        return $file;
    }

    // --- Relationships ---

    public function businesses()
    {
        return $this->hasMany(Business::class);
    }

    public function companies()
    {
        return $this->hasMany(Company::class);
    }

    public function skills()
    {
        return $this->belongsToMany(Skill::class, 'user_skill')->withTimestamps();
    }

    public function getSkillListAttribute(): string
    {
        return $this->skills->pluck('name')->implode(', ');
    }

    /**
     * Replace the person's skills with the comma-separated names, found by name or created like the import does.
     */
    public function syncSkillNames(?string $list): void
    {
        $names = collect(preg_split('/[,;]+/', (string) $list))
            ->map(fn (string $name) => trim($name))
            ->filter(fn (string $name) => $name !== '' && mb_strlen($name) <= 100)
            ->unique(fn (string $name) => mb_strtolower($name))
            ->take(30);

        $this->skills()->sync($names->map(fn (string $name) => Skill::firstOrCreate(['name' => $name])->id)->all());
    }

    public function memberOfBusinesses()
    {
        return $this->belongsToMany(Business::class, 'business_user')->withPivot('position')->withTimestamps();
    }

    public function receivedMessages()
    {
        return $this->hasMany(Message::class, 'recipient_id');
    }

    public function sentCollabs()
    {
        return $this->hasMany(Collab::class, 'sender_id');
    }

    /**
     * Students and alumni connect with each other while both profiles are visible; admin accounts are staff and neither send nor receive collab requests.
     */
    public function canCollabWith(User $other): bool
    {
        return ! $this->isAdmin() && ! $other->isAdmin() && $this->id !== $other->id && $this->is_visible && $other->is_visible;
    }

    public function collabStatusWith(?User $user)
    {
        if (! $user) {
            return null;
        }

        $collab = Collab::between($this->id, $user->id)->first();

        return $collab ? $collab->status : null;
    }

    // --- Helpers ---

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isPublic(): bool
    {
        return $this->is_visible && ! $this->isAdmin();
    }

    public function isEntrepreneur(): bool
    {
        return strtolower($this->current_status ?? '') === self::CAREER_ENTREPRENEUR;
    }

    public function isIntrapreneur(): bool
    {
        return strtolower($this->current_status ?? '') === self::CAREER_INTRAPRENEUR;
    }

    public function getFullTitledNameAttribute(): string
    {
        return trim(($this->prefix_title ?? '').' '.$this->name.' '.($this->suffix_title ?? ''));
    }

    public function getDisplayStatusAttribute(): string
    {
        return str_contains(strtolower($this->student_status ?? ''), 'alumni') ? 'Alumni' : 'Student';
    }

    // --- Scopes ---

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_ADMIN);
    }

    public function scopeNonAdmins(Builder $query): Builder
    {
        return $query->where('role', '!=', self::ROLE_ADMIN);
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_visible', true)->nonAdmins();
    }

    public function scopeCareer(Builder $query, string ...$statuses): Builder
    {
        $normalised = array_map(fn (string $status) => strtolower($status), $statuses);
        if ($normalised === []) {
            return $query->whereRaw('1 = 0');
        }

        return count($normalised) === 1
            ? $query->whereRaw('LOWER(current_status) = ?', $normalised)
            : $query->whereRaw('LOWER(current_status) IN ('.implode(', ', array_fill(0, count($normalised), '?')).')', $normalised);
    }

    public function scopeFilledColumn(Builder $query, string $column): Builder
    {
        return $query->whereNotNull($column)->where($column, '!=', '');
    }

    public function scopeWithTestimony(Builder $query): Builder
    {
        return $query->filledColumn('testimony');
    }

    /**
     * Four-digit enrollment years in numeric order; anything else counts as 0.
     */
    public function scopeOrderByEnrollmentYear($query, string $direction)
    {
        return $query->orderByRaw("CASE WHEN year_of_enrollment REGEXP '^[0-9]{4}$' THEN CAST(year_of_enrollment AS UNSIGNED) ELSE 0 END {$direction}");
    }

    // --- Contact details on the profile ---

    public function hasContactDetails(bool $withLinkedin = true): bool
    {
        return (bool) ($this->whatsapp || $this->email || ($withLinkedin && $this->linkedin));
    }

    /**
     * Contacts show when the person allows it, to the people they accepted a collab with (accepting says so), and always to admins.
     */
    public function contactsVisibleTo(?User $viewer): bool
    {
        if ($this->show_contact_details || $viewer?->isAdmin()) {
            return true;
        }

        return $viewer !== null && $this->collabStatusWith($viewer) === 'accepted';
    }
}
