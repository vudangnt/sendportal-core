<?php

declare(strict_types=1);

namespace Sendportal\Base\Services\Messages;

use InvalidArgumentException;

class MessageOptions
{
    /** @var string|null */
    private $listUnsubscribeUrl = null;

    /** @var bool */
    private $listUnsubscribeOneClick = false;

    /** @var string */
    private $to;

    /** @var string */
    private $fromEmail;

    /** @var string */
    private $fromName;

    /** @var string|null */
    private $replyTo;

    /** @var string */
    private $subject;

    /** @var string */
    private $body;

    /** @var MessageTrackingOptions */
    private $trackingOptions;

    /** @var array<int, array{filename: string, content_type: string, body: string}> */
    private $attachments = [];

    /**
     * @return string
     */
    public function getTo(): string
    {
        return $this->to;
    }

    public function setTo(string $to): self
    {
        $this->to = $to;

        return $this;
    }

    /**
     * @return string
     */
    public function getFromEmail(): string
    {
        return $this->fromEmail;
    }

    public function setFromEmail(string $fromEmail): self
    {
        $this->fromEmail = $fromEmail;

        return $this;
    }

    /**
     * @return string
     */
    public function getFromName(): string
    {
        return $this->fromName;
    }

    public function setFromName(string $fromName): self
    {
        $this->fromName = $fromName;

        return $this;
    }

    public function getReplyTo(): ?string
    {
        return $this->replyTo;
    }

    public function setReplyTo(?string $replyTo): self
    {
        $this->replyTo = $replyTo !== null && trim($replyTo) !== '' ? $replyTo : null;

        return $this;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body): self
    {
        $this->body = $body;

        return $this;
    }

    public function getTrackingOptions(): MessageTrackingOptions
    {
        return $this->trackingOptions;
    }

    public function setTrackingOptions(MessageTrackingOptions $trackingOptions): self
    {
        $this->trackingOptions = $trackingOptions;

        return $this;
    }

    /** @return array<int, array{filename: string, content_type: string, body: string}> */
    public function getAttachments(): array
    {
        return $this->attachments;
    }

    /** @param array<int, array{filename: string, content_type: string, body: string}> $attachments */
    public function setAttachments(array $attachments): self
    {
        $this->attachments = $attachments;

        return $this;
    }

    /**
     * RFC 8058 unsubscribe target. With $oneClick the mail client may POST
     * "List-Unsubscribe=One-Click" to the URL, so it must unsubscribe without a page.
     *
     * @throws InvalidArgumentException when the URL is not a plain https URL safe for a header
     */
    public function setListUnsubscribe(?string $url, bool $oneClick = false): self
    {
        if ($url !== null && ! self::isSafeListUnsubscribeUrl($url)) {
            throw new InvalidArgumentException('List-Unsubscribe URL must be a plain https URL.');
        }

        $this->listUnsubscribeUrl = $url;
        $this->listUnsubscribeOneClick = $oneClick;

        return $this;
    }

    /** SES v2 caps a header value at 995 characters; the URL is wrapped in "<>". */
    public const LIST_UNSUBSCRIBE_URL_MAX = 990;

    public static function isSafeListUnsubscribeUrl(string $url): bool
    {
        return strlen($url) <= self::LIST_UNSUBSCRIBE_URL_MAX
            && preg_match('/[\s<>\x00-\x1f\x7f]/', $url) !== 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        if ($this->listUnsubscribeUrl === null) {
            return [];
        }

        $headers = ['List-Unsubscribe' => '<' . $this->listUnsubscribeUrl . '>'];

        if ($this->listUnsubscribeOneClick) {
            $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }

        return $headers;
    }
}
