<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DatabaseNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $this->localeFrom($request->header('Accept-Language'));
        $data = is_array($this->data) ? $this->data : [];
        $localized = data_get($data, $locale, data_get($data, 'en', []));
        $localized = is_array($localized) ? $localized : [];
        $english = data_get($data, 'en', []);
        $english = is_array($english) ? $english : [];

        return [
            'id' => $this->id,
            'type' => data_get($data, 'event', $this->type),
            'title' => $localized['title'] ?? $english['title'] ?? '',
            'body' => $localized['body'] ?? $english['body'] ?? '',
            'action_type' => data_get($data, 'action_type'),
            'action_id' => data_get($data, 'action_id'),
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function localeFrom(?string $header): string
    {
        $language = strtolower(trim(explode(',', (string) $header)[0]));
        $base = strtolower((string) strtok($language, '-_'));

        return in_array($base, ['en', 'ar'], true) ? $base : 'en';
    }
}
