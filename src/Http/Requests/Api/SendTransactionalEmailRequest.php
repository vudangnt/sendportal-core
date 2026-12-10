<?php

declare(strict_types=1);

namespace Sendportal\Base\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Sendportal\Base\Services\Messages\MessageOptions;
use Sendportal\Base\Services\Transactional\AttachmentFetcher;

class SendTransactionalEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usingTemplate = filled($this->input('template_code'));

        return [
            'from' => 'required|array',
            'from.email' => 'required|email',
            'from.name' => 'nullable|string|max:255',

            'to' => 'required|array|min:1',
            'to.*.email' => 'required|email',
            'to.*.name' => 'nullable|string|max:255',

            'cc' => 'nullable|array',
            'cc.*.email' => 'required|email',
            'cc.*.name' => 'nullable|string|max:255',

            'bcc' => 'nullable|array',
            'bcc.*.email' => 'required|email',
            'bcc.*.name' => 'nullable|string|max:255',

            'subject' => ($usingTemplate ? 'nullable' : 'required') . '|string|max:998',

            'content' => $usingTemplate ? 'nullable|array' : 'required|array',
            'content.type' => ($usingTemplate ? 'nullable' : 'required') . '|in:html,mime',
            'content.html' => 'nullable|string',
            'content.text' => 'nullable|string',
            'content.mime' => 'nullable|string',

            'template_code' => 'nullable|string|max:64|regex:/^[a-z0-9 _-]+$/',
            'variables'     => 'nullable|array',

            // Files are downloaded from these public URLs at request time and
            // attached to the email (see AttachmentFetcher for the size/SSRF rules).
            'attachments'              => 'nullable|array|max:' . AttachmentFetcher::MAX_COUNT,
            'attachments.*.url'        => 'required|url|max:2048',
            'attachments.*.filename'   => 'nullable|string|max:255',

            'tracking' => 'nullable|array',
            'tracking.open' => 'nullable|boolean',
            'tracking.click' => 'nullable|boolean',

            'metadata' => 'nullable|array',

            // Caller's own opt-out link, sent as an RFC 8058 List-Unsubscribe header.
            // one_click=true promises the URL unsubscribes on a bare POST (no page, no login).
            'list_unsubscribe' => 'nullable|array',
            'list_unsubscribe.url' => [
                'required_with:list_unsubscribe',
                'string',
                'max:' . MessageOptions::LIST_UNSUBSCRIBE_URL_MAX,
                static function (string $attribute, $value, \Closure $fail) {
                    if (! is_string($value) || ! MessageOptions::isSafeListUnsubscribeUrl($value)) {
                        $fail('The list_unsubscribe.url must be a plain https URL.');
                    }
                },
            ],
            'list_unsubscribe.one_click' => 'nullable|boolean',
        ];
    }
}
