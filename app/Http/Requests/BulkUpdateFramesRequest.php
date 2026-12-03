<?php

namespace App\Http\Requests;

use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Models\FrameOption;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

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
     * Categories, colours and themes are option ids of their kind.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'frames' => ['required', 'array'],
            'frames.*' => ['string', 'distinct', Rule::exists('frames', 'uuid')],
            'add_category' => ['required_without_all:remove_category,orientation,hidden,color,theme', 'prohibits:remove_category,orientation,hidden,color,theme', 'integer', $this->optionOf(FrameOptionKind::Category)],
            'remove_category' => ['prohibits:orientation,hidden,color,theme', 'integer', $this->optionOf(FrameOptionKind::Category)],
            'orientation' => ['prohibits:hidden,color,theme', Rule::enum(FrameOrientation::class)],
            'hidden' => ['prohibits:color,theme', 'boolean'],
            'color' => ['filled', 'prohibits:theme', 'integer', $this->optionOf(FrameOptionKind::Color)],
            'theme' => ['filled', 'integer', $this->optionOf(FrameOptionKind::Theme)],
        ];
    }

    private function optionOf(FrameOptionKind $kind): Exists
    {
        return Rule::exists(FrameOption::class, 'id')->where('kind', $kind);
    }
}
