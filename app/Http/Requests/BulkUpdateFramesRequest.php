<?php

namespace App\Http\Requests;

use App\Enums\FrameCategory;
use App\Enums\FrameOrientation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One change applied to the frames selected in the library: add or remove a
 * category, set the format, or hide or show them.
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
            'add_category' => ['required_without_all:remove_category,orientation,hidden', 'prohibits:remove_category,orientation,hidden', Rule::enum(FrameCategory::class)],
            'remove_category' => ['prohibits:orientation,hidden', Rule::enum(FrameCategory::class)],
            'orientation' => ['prohibits:hidden', Rule::enum(FrameOrientation::class)],
            'hidden' => ['boolean'],
        ];
    }
}
