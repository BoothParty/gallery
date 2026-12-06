<?php

namespace App\Http\Requests;

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameOption;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * One change made on the frames screen: only the fields sent are saved.
 */
class UpdateFrameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * One category at a time and one slot change after another, rather than
     * the whole list: two quick changes land right whatever order the server
     * takes them in. Categories, colours and themes are option ids of their
     * kind: one deleted meanwhile by another admin is a validation error.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Frame $frame */
        $frame = $this->route('frame');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'add_category' => ['sometimes', 'prohibits:remove_category', 'integer', $this->optionOf(FrameOptionKind::Category)],
            'remove_category' => ['sometimes', 'integer', $this->optionOf(FrameOptionKind::Category)],
            'orientation' => ['sometimes', Rule::enum(FrameOrientation::class)],
            'hidden' => ['sometimes', 'boolean'],
            'color' => ['sometimes', 'nullable', 'integer', $this->optionOf(FrameOptionKind::Color)],
            'theme' => ['sometimes', 'nullable', 'integer', $this->optionOf(FrameOptionKind::Theme)],
            'assignments' => ['sometimes', 'list'],
            'assignments.*' => ['array:layer,variant,page_id'],
            'assignments.*.layer' => ['required', Rule::enum(FrameLayer::class)],
            'assignments.*.variant' => ['required', Rule::enum(FrameVariant::class)],
            'assignments.*.page_id' => [
                'present', 'nullable', 'integer',
                Rule::exists('frame_pages', 'id')->where('frame_id', $frame->id),
            ],
        ];
    }

    private function optionOf(FrameOptionKind $kind): Exists
    {
        return Rule::exists(FrameOption::class, 'id')->where('kind', $kind);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignments.*.page_id.exists' => 'This page is not part of the frame.',
        ];
    }
}
