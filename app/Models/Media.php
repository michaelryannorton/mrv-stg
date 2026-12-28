<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A picture in the library, held as WebP files at set widths on the public disk. */
class Media extends Model
{
    protected $table = 'media';

    /** Address of the public disk's media folder, as written into pages. */
    public const URL_PREFIX = '/storage/media/';

    /** The licenses a picture in the library may have. Exceptions stay as files in the code, each with a decision. */
    public const LICENSES = [
        'own' => 'Our own work',
        'public-domain' => 'Public domain',
        'cc0' => 'CC0',
        'cc-by' => 'CC BY',
        'cc-by-sa' => 'CC BY-SA',
    ];

    protected $fillable = ['key', 'original_name', 'width', 'height', 'widths', 'bytes', 'alt', 'caption', 'credit', 'license', 'source_url', 'uploaded_by'];

    protected $casts = ['widths' => 'array', 'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer'];

    public function url(?int $width = null): string
    {
        return self::URL_PREFIX.$this->key.'/'.($width ?? max($this->widths)).'.webp';
    }

    /** The smallest copy that was made, for lists. Which widths exist depends on the picture, so a list never names one. */
    public function thumbnail(): string
    {
        return $this->url(min($this->widths));
    }

    public function srcSet(): string
    {
        return implode(', ', array_map(fn (int $width) => $this->url($width)." {$width}w", $this->widths));
    }

    public static function findByUrl(string $url): ?self
    {
        return preg_match('#^'.preg_quote(self::URL_PREFIX, '#').'([a-z0-9]+)/\d+\.webp$#', $url, $match)
            ? self::where('key', $match[1])->first()
            : null;
    }

    /** @return list<string> */
    public function missingDetails(): array
    {
        return array_values(array_filter([
            trim($this->alt) === '' ? 'a description (alt text)' : null,
            trim($this->credit) === '' ? 'a credit' : null,
            isset(self::LICENSES[$this->license]) ? null : 'a license',
        ]));
    }

    public function creditLine(): string
    {
        $license = $this->license === 'own' ? '' : self::LICENSES[$this->license] ?? '';

        return trim($this->caption.' '.$this->credit.($license !== '' ? " ({$license})" : ''));
    }
}
