<?php

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SendTrackSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('sendSuggestion');
    }

    /**
     * Picked catalogue tracks are only processed for public rooms; private rooms keep the free-text message.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tracks' => ['nullable', 'array', 'max:'.config('track_suggestions.max_tracks_per_submission')],
            'tracks.*' => ['string', 'regex:/^\d{1,20}$/'],
            'suggestion' => [
                Rule::requiredIf(fn () => ! $this->acceptsCatalogTracks() || empty($this->input('tracks'))),
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function trackIds(): array
    {
        return $this->acceptsCatalogTracks() ? array_values($this->validated('tracks') ?? []) : [];
    }

    public function acceptsCatalogTracks(): bool
    {
        $room = $this->route('room');

        return $room instanceof Room && $room->is_public;
    }
}
