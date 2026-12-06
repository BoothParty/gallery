<?php

namespace App\Http\Requests;

use App\Enums\FrameCategory;
use App\Enums\FrameColor;
use App\Enums\FrameOrientation;
use App\Enums\FrameTheme;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One change applied to the frames selected in the library: add or remove a
 * category, set the format, the colour or the theme, or hide or show them.
 */
class BulkUpdateFramesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'frames' => ['required', 'array'],
            'frames.*' => ['string', 'distinct', Rule::exists('frames', 'uuid')],
            'add_category' => ['required_without_all:remove_category,orientation,hidden,color,theme', 'prohibits:remove_category,orientation,hidden,color,theme', Rule::enum(FrameCategory::class)],
            'remove_category' => ['prohibits:orientation,hidden,color,theme', Rule::enum(FrameCategory::class)],
            'orientation' => ['prohibits:hidden,color,theme', Rule::enum(FrameOrientation::class)],
            'hidden' => ['prohibits:color,theme', 'boolean'],
            'color' => ['filled', 'prohibits:theme', Rule::enum(FrameColor::class)],
            'theme' => ['filled', Rule::enum(FrameTheme::class)],
        ];
    }
}
