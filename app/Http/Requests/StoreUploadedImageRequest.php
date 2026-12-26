<?php

namespace App\Http\Requests;

use App\Support\Enums\DuplicateMode;
use App\Support\UploadedImageData;
use App\Support\UploadLimits;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates one image of the browser-side upload from the files themselves (type from bytes, size, dimensions). */
class StoreUploadedImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is behind the auth middleware
    }

    public function rules(): array
    {
        $kilobytes = fn (int $bytes) => intdiv($bytes, 1024);

        return [
            'id' => ['required', 'string', 'regex:' . UploadLimits::UUID_V4_PATTERN],
            'original' => ['required', 'file', 'max:' . $kilobytes(UploadLimits::ORIGINAL_MAX_BYTES), 'mimetypes:' . implode(',', UploadLimits::ORIGINAL_MIME_TYPES)],
            'scaled' => ['required', 'file', 'max:' . $kilobytes(UploadLimits::SCALED_MAX_BYTES), 'mimetypes:image/webp'],
            'thumbnail' => ['required', 'file', 'max:' . $kilobytes(UploadLimits::THUMBNAIL_MAX_BYTES), 'mimetypes:image/webp'],
            'category' => ['nullable', 'integer', Rule::exists('image_categories', 'id')->where('owner_id', $this->user()->id)],
            'tags' => ['nullable', 'array', 'max:' . UploadLimits::MAX_TAGS_PER_IMAGE],
            'tags.*' => ['string'],
            'albums' => ['nullable', 'array', 'max:' . UploadLimits::MAX_ALBUMS_PER_IMAGE],
            'albums.*' => ['integer'],
            'dup_mode' => ['required', Rule::enum(DuplicateMode::class)],
            'dup_percent' => ['nullable', 'integer', 'between:' . UploadLimits::DUP_PERCENT_MIN . ',' . UploadLimits::DUP_PERCENT_MAX],
            'force' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // The file rules above must pass first: getimagesize only makes sense on files of the right type.
            if ($validator->errors()->hasAny(['original', 'scaled', 'thumbnail'])) {
                return;
            }

            $original = @getimagesize($this->file('original')->getRealPath());
            // The type comes from the image header (the bytes), never from the file name or the browser's claim.
            if ($original === false || !in_array($original['mime'], UploadLimits::ORIGINAL_MIME_TYPES, true) || $original[0] < 1 || $original[1] < 1 || max($original[0], $original[1]) > UploadLimits::ORIGINAL_MAX_SIDE_PX) {
                $validator->errors()->add('original', 'The original is not a readable image of a supported type and size.');
            }

            $scaled = @getimagesize($this->file('scaled')->getRealPath());
            $fitsLandscape = $scaled !== false && $scaled[0] <= UploadLimits::SCALED_LONG_SIDE_PX && $scaled[1] <= UploadLimits::SCALED_SHORT_SIDE_PX;
            $fitsPortrait = $scaled !== false && $scaled[0] <= UploadLimits::SCALED_SHORT_SIDE_PX && $scaled[1] <= UploadLimits::SCALED_LONG_SIDE_PX;
            if ($scaled === false || $scaled['mime'] !== 'image/webp') {
                $validator->errors()->add('scaled', 'The scaled copy must be a webp image.');
            } elseif (!$fitsLandscape && !$fitsPortrait) {
                $long = UploadLimits::SCALED_LONG_SIDE_PX;
                $short = UploadLimits::SCALED_SHORT_SIDE_PX;
                $validator->errors()->add('scaled', "The scaled copy must fit in {$long}x{$short} (or {$short}x{$long}).");
            }

            $thumbnail = @getimagesize($this->file('thumbnail')->getRealPath());
            if ($thumbnail === false || $thumbnail['mime'] !== 'image/webp') {
                $validator->errors()->add('thumbnail', 'The thumbnail must be a webp image.');
            } elseif (max($thumbnail[0], $thumbnail[1]) > UploadLimits::THUMBNAIL_MAX_SIDE_PX || min($thumbnail[0], $thumbnail[1]) < 1) {
                $validator->errors()->add('thumbnail', 'The thumbnail must be at most ' . UploadLimits::THUMBNAIL_MAX_SIDE_PX . ' pixels on its longest side.');
            }
        }];
    }

    public function toData(): UploadedImageData
    {
        return new UploadedImageData(
            id: strtolower($this->validated('id')),
            original: $this->file('original'),
            scaled: $this->file('scaled'),
            thumbnail: $this->file('thumbnail'),
            categoryId: $this->validated('category') === null ? null : (int) $this->validated('category'),
            tagNames: array_values($this->validated('tags') ?? []),
            albumIds: array_map('intval', array_values($this->validated('albums') ?? [])),
            duplicateMode: DuplicateMode::from($this->validated('dup_mode')),
            duplicatePercent: (int) ($this->validated('dup_percent') ?? UploadLimits::DUP_PERCENT_DEFAULT),
            force: $this->boolean('force'),
        );
    }
}
