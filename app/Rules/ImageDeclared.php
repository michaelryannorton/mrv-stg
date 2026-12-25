<?php

namespace App\Rules;

use App\Support\Pictures\ImageDeclaration;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Goes on the `no_ai` field of a form that adds an image: it fails when the request carries an image (a file in one of
 * the given fields, or an address in one of the address fields) and the box that says the image was not created or
 * altered by AI tools is not ticked. It runs when the field is absent.
 */
class ImageDeclared implements DataAwareRule, ValidationRule
{
    public bool $implicit = true;

    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  list<string>  $files  fields that hold an uploaded file
     * @param  list<string>  $addresses  fields that hold the web address of an image
     */
    public function __construct(private array $files = ['picture'], private array $addresses = []) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $carries = false;
        foreach ($this->files as $field) {
            $carries = $carries || ($this->data[$field] ?? null) instanceof UploadedFile;
        }
        foreach ($this->addresses as $field) {
            $carries = $carries || trim((string) ($this->data[$field] ?? '')) !== '';
        }

        if ($carries && ! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            $fail(ImageDeclaration::MESSAGE);
        }
    }
}
