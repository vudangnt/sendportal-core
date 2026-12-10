<?php

declare(strict_types=1);

namespace Sendportal\Base\Adapters;

use Aws\Result;
use Aws\Ses\SesClient;
use Aws\SesV2\SesV2Client;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Arr;
use Sendportal\Base\Services\Messages\MessageTrackingOptions;
use Sendportal\Base\Traits\ThrottlesSending;
use Symfony\Component\Mime\Email;

class SesMailAdapter extends BaseMailAdapter
{
    use ThrottlesSending;

    /** @var SesClient */
    protected $client;

    /** @var SesV2Client|null */
    protected $clientV2;

    /**
     * @throws BindingResolutionException
     */
    public function send(string $fromEmail, string $fromName, string $toEmail, string $subject, MessageTrackingOptions $trackingOptions, string $content, array $attachments = [], ?string $replyTo = null, array $headers = []): string
    {
        // TODO(david): It isn't clear whether it is possible to set per-message tracking for SES.

        // Attachments require a raw MIME message. The v1 SendRawEmail API caps the
        // encoded message at 10MB, so attachment sends go through SES v2 (40MB).
        // v1 SendEmail cannot set custom headers, so a send with headers (e.g. RFC 8058
        // List-Unsubscribe) goes through SES v2 as well. Otherwise the v1 path is unchanged.
        $replyTo = ($replyTo !== null && trim($replyTo) !== '') ? $replyTo : null;

        if ($attachments !== []) {
            return $this->sendRawV2($fromEmail, $fromName, $toEmail, $subject, $content, $attachments, $replyTo, $headers);
        }

        if ($headers !== []) {
            return $this->sendSimpleV2($fromEmail, $fromName, $toEmail, $subject, $content, $replyTo, $headers);
        }

        $result = $this->throttleSending(function () use ($fromEmail, $fromName, $toEmail, $subject, $content, $replyTo) {
            $params = [
                'Source' => $fromName . ' <' . $fromEmail . '>',

                'Destination' => [
                    'ToAddresses' => [$toEmail],
                ],

                'Message' => [
                    'Subject' => [
                        'Data' => $subject,
                    ],
                    'Body' => [
                        'Html' => [
                            'Data' => $content,
                        ],
                    ],
                ],
                'ConfigurationSetName' => Arr::get($this->config, 'configuration_set_name'),
            ];

            if ($replyTo !== null) {
                $params['ReplyToAddresses'] = [$replyTo];
            }

            return $this->resolveClient()->sendEmail($params);
        });

        return $this->resolveMessageId($result);
    }

    /**
     * Send a message with custom headers via SES v2 SendEmail (Simple content).
     *
     * Same From/Reply-To/configuration set as the v1 path, so tracking and the SNS
     * webhook are unaffected; v2 is used only because v1 cannot carry custom headers.
     *
     * @param array<string, string> $headers
     * @throws BindingResolutionException
     */
    protected function sendSimpleV2(string $fromEmail, string $fromName, string $toEmail, string $subject, string $content, ?string $replyTo, array $headers): string
    {
        $headerList = [];
        foreach ($headers as $name => $value) {
            $headerList[] = ['Name' => $name, 'Value' => $value];
        }

        $params = [
            'FromEmailAddress' => $fromName . ' <' . $fromEmail . '>',
            'Destination' => ['ToAddresses' => [$toEmail]],
            'Content' => [
                'Simple' => [
                    'Subject' => ['Data' => $subject, 'Charset' => 'UTF-8'],
                    'Body' => ['Html' => ['Data' => $content, 'Charset' => 'UTF-8']],
                    'Headers' => $headerList,
                ],
            ],
            'ConfigurationSetName' => Arr::get($this->config, 'configuration_set_name'),
        ];

        if ($replyTo !== null) {
            $params['ReplyToAddresses'] = [$replyTo];
        }

        $result = $this->throttleSending(function () use ($params) {
            return $this->resolveClientV2()->sendEmail(array_filter($params));
        });

        return $this->resolveMessageId($result);
    }

    /**
     * Send a message with attachments as raw MIME via the SES v2 API.
     *
     * SES applies the configuration set's open/click tracking to raw messages too
     * (an HTML part is present), so tracking still flows to the SNS webhook.
     *
     * @param array<int, array{filename: string, content_type: string, body: string}> $attachments
     * @param array<string, string> $headers
     * @throws BindingResolutionException
     */
    protected function sendRawV2(string $fromEmail, string $fromName, string $toEmail, string $subject, string $content, array $attachments, ?string $replyTo = null, array $headers = []): string
    {
        $email = (new Email())
            ->from(trim($fromName) !== '' ? sprintf('%s <%s>', $fromName, $fromEmail) : $fromEmail)
            ->to($toEmail)
            ->subject($subject)
            ->html($content);

        if ($replyTo !== null && trim($replyTo) !== '') {
            $email->replyTo($replyTo);
        }

        foreach ($headers as $name => $value) {
            $email->getHeaders()->addTextHeader($name, $value);
        }

        foreach ($attachments as $attachment) {
            $email->attach(
                $attachment['body'],
                $attachment['filename'] ?? 'attachment',
                $attachment['content_type'] ?? 'application/octet-stream'
            );
        }

        $raw = $email->toString();

        $result = $this->throttleSending(function () use ($raw) {
            return $this->resolveClientV2()->sendEmail(array_filter([
                'Content' => ['Raw' => ['Data' => $raw]],
                'ConfigurationSetName' => Arr::get($this->config, 'configuration_set_name'),
            ]));
        });

        return Arr::get($result->toArray(), 'MessageId');
    }

    /**
     * @throws BindingResolutionException
     */
    protected function resolveClientV2(): SesV2Client
    {
        if ($this->clientV2) {
            return $this->clientV2;
        }

        $this->clientV2 = app()->make('aws')->createClient('sesv2', [
            'region' => Arr::get($this->config, 'region'),
            'credentials' => [
                'key' => Arr::get($this->config, 'key'),
                'secret' => Arr::get($this->config, 'secret'),
            ]
        ]);

        return $this->clientV2;
    }

    /**
     * @throws BindingResolutionException
     */
    protected function resolveClient(): SesClient
    {
        if ($this->client) {
            return $this->client;
        }

        $this->client = app()->make('aws')->createClient('ses', [
            'region' => Arr::get($this->config, 'region'),
            'credentials' => [
                'key' => Arr::get($this->config, 'key'),
                'secret' => Arr::get($this->config, 'secret'),
            ]
        ]);

        return $this->client;
    }

    protected function resolveMessageId(Result $result): string
    {
        return Arr::get($result->toArray(), 'MessageId');
    }

    /**
     * https://docs.aws.amazon.com/ses/latest/APIReference/API_GetSendQuota.html
     *
     * @throws BindingResolutionException
     */
    public function getSendQuota(): array
    {
        return $this->resolveClient()->getSendQuota()->toArray();
    }
}
