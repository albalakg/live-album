<?php

namespace App\Http\Requests;

use App\Services\Enums\EventGalleryTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            // 'description' => 'sometimes|nullable|string|max:1000',
            'starts_at' => 'sometimes|required|date|after:now',
            'event_type' => [
                'nullable',
                'string',
                'in:wedding,barmitzvah,birthday,brit,corporate,party,festival',
            ],
            'image' => [
                'nullable',
                'file',
                'max:10240', // 10MB
                'mimetypes:image/*',
            ],
            'config.preview_site_display_image'         => ['nullable', 'in:true,false'],
            'config.preview_site_display_name'          => ['nullable', 'in:true,false'],
            'config.preview_site_display_date'          => ['nullable', 'in:true,false'],
            'config.preview_guests_assets_in_gallery'   => ['nullable', 'in:true,false'],
            'config.preview_owners_assets_in_gallery'   => ['nullable', 'in:true,false'],
            'config.preview_qr_in_gallery'                          => ['nullable', 'in:true,false'],
            'config.video_upload_enabled'                           => ['nullable', 'in:true,false'],
            'config.preview_link_to_album_page_from_upload_page'    => ['nullable', 'in:true,false'],
            'config.manual_photo_approval'                          => ['nullable', 'in:true,false'],
            'config.welcome_text'                                   => ['nullable', 'string', 'max:255'],
            'config.couple_names'                                   => ['nullable', 'string', 'max:255'],
            'config.venue_name'                                     => ['nullable', 'string', 'max:255'],
            'config.venue_address'                                  => ['nullable', 'string', 'max:255'],
            'config.waze_link'                                      => ['nullable', 'string', 'max:500', 'regex:/^$|^https:\/\//i'],
            'config.gift_link'                                      => ['nullable', 'string', 'max:500', function (string $attribute, $value, \Closure $fail) {
                $link = trim((string) $value);
                if ($link === '') {
                    return;
                }
                if (!\App\Services\Gifts\GiftLink::isValid($link)) {
                    $fail('קישור המתנה חייב להיות כתובת https תקינה באורך סביר.');
                }
            }],
            'config.gift_enabled'                                   => ['nullable', function (string $attribute, $value, \Closure $fail) {
                if (!in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                    $fail('The gift enabled field must be true or false.');
                }
            }],
            'config.gift_mode'                                      => ['nullable', 'string', 'in:external_link'],
            'config.image_display_time'                             => ['nullable', 'integer', 'min:1', 'max:120'],
            'config.video_display_time'                             => ['nullable', 'integer', 'min:1', 'max:300'],
            'config.displayed_gallery' => [
                'nullable',
                'string',
                'max:30',
                Rule::in(EventGalleryTypeEnum::allowedValues()),
            ],
            // JSON string ({"disabled_tools":[...]}) so an empty list survives multipart/form-data.
            'config.photo_editor_options' => ['nullable', 'string', 'max:1000'],
            // v3 setup choices. chosen_tools arrives as an array (JSON body or
            // multipart config[chosen_tools][0..]) or as a JSON string ("[]" keeps an
            // empty selection, which multipart would otherwise drop).
            'config.chosen_tools' => [
                'nullable',
                function (string $attribute, $value, \Closure $fail) {
                    $tools = $value;
                    if (is_string($tools)) {
                        $tools = json_decode($tools, true);
                    }
                    if (!is_array($tools)) {
                        $fail('The chosen tools must be a list.');
                        return;
                    }
                    $allowed = ['guests', 'tasks', 'budget', 'vendors', 'page', 'std', 'msg', 'seat', 'album', 'live', 'qr', 'trivia'];
                    foreach ($tools as $tool) {
                        if (!is_string($tool) || !in_array($tool, $allowed, true)) {
                            $fail('The chosen tools contain an unknown tool.');
                            return;
                        }
                    }
                },
            ],
            'config.guest_estimate'                                 => ['nullable', 'string', 'max:64'],
            'config.planning_stage'                                 => ['nullable', 'string', 'max:64'],
            // JSON string: {"name":{"position":"top|bottom","color":"#rrggbb"},"date":{...}}
            'config.upload_page_options' => ['nullable', 'string', 'max:1000'],
            'config.live_screen_options' => ['nullable', 'array'],
            'config.live_screen_options.qr_corner' => [
                'nullable',
                'string',
                Rule::in(['bottom-start', 'bottom-end', 'top-start', 'top-end']),
            ],
            'config.live_screen_options.ken_burns_intensity' => [
                'nullable',
                'string',
                Rule::in(['subtle', 'medium']),
            ],
            'config.live_screen_options.mosaic_size' => [
                'nullable',
                'string',
                Rule::in(['3x3', '4x4']),
            ],
            'config.live_screen_options.masonry_density' => [
                'nullable',
                'string',
                Rule::in(['cozy', 'dense']),
            ],
            'config.live_screen_options.polaroid_count' => ['nullable', 'integer', 'min:4', 'max:16'],
            'config.live_screen_options.spotlight_hold_seconds' => ['nullable', 'integer', 'min:2', 'max:30'],
        ];
    }
}
