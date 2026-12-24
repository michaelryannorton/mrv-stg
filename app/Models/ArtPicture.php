<?php

namespace App\Models;

use App\Models\Concerns\HasPictureRights;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A picture on an art page: an upload in the picture library, or the address of a picture elsewhere. */
class ArtPicture extends Model
{
    use HasPictureRights;

    protected $fillable = ['artwork_id', 'artist_id', 'media_id', 'url', 'link', 'credit', 'license', 'license_url', 'approved', 'in_review', 'position', 'added_by', 'rights_given_by', 'rights_given_at', 'rights_given_text'];

    protected $casts = ['approved' => 'boolean', 'in_review' => 'boolean', 'position' => 'integer', 'rights_given_at' => 'datetime'];

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function address(): string
    {
        return $this->media ? $this->media->url() : $this->url;
    }

    /** @return array{url: string, credit: string, link: string, license: string, approved: bool} what a page is sent */
    public function forPage(): array
    {
        return [
            'url' => $this->address(),
            'credit' => $this->credit,
            'link' => $this->link !== '' ? $this->link : $this->address(),
            'license' => $this->license,
            'approved' => $this->isShown(),
        ];
    }
}
