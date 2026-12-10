<?php

namespace Sendportal\Base\Adapters;

use Illuminate\Support\Arr;
use Sendportal\Base\Services\Messages\MessageTrackingOptions;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * SMTP through Symfony Mailer (SwiftMailer is gone from Laravel 9). Ported from upstream
 * mettle/sendportal-core 2e23d9a, keeping this fork's attachments guard and reply-to.
 */
class SmtpAdapter extends BaseMailAdapter
{
    /** @var EsmtpTransport */
    protected $transport;

    public function send(string $fromEmail, string $fromName, string $toEmail, string $subject, MessageTrackingOptions $trackingOptions, string $content, array $attachments = [], ?string $replyTo = null, array $headers = []): string
    {
        $this->guardAttachments($attachments);

        // A TransportException is deliberately not caught. SwiftMailer's version swallowed
        // it and returned '-1', which callers read as a message id, so failed sends were
        // stamped sent_at. The other adapters let failures propagate too.
        $sentMessage = $this->resolveTransport()->send(
            $this->resolveMessage($subject, $content, $fromEmail, $fromName, $toEmail, $replyTo)
        );

        return $this->resolveMessageId($sentMessage);
    }

    protected function resolveTransport(): EsmtpTransport
    {
        if ($this->transport) {
            return $this->transport;
        }

        $encryption = Arr::get($this->config, 'encryption');

        $scheme = ! is_null($encryption) && $encryption === 'tls'
            ? ((Arr::get($this->config, 'port') == 465) ? 'smtps' : 'smtp')
            : 'smtp';

        $dsn = new Dsn(
            $scheme,
            (string) Arr::get($this->config, 'host'),
            Arr::get($this->config, 'username'),
            Arr::get($this->config, 'password'),
            Arr::get($this->config, 'port') !== null ? (int) Arr::get($this->config, 'port') : null
        );

        $this->transport = (new EsmtpTransportFactory())->create($dsn);

        return $this->transport;
    }

    protected function resolveMessage(string $subject, string $content, string $fromEmail, string $fromName, string $toEmail, ?string $replyTo = null): Email
    {
        $msg = (new Email())
            ->from(new Address($fromEmail, $fromName))
            ->to($toEmail)
            ->subject($subject)
            ->html($content);

        if ($replyTo !== null && trim($replyTo) !== '') {
            $msg->replyTo($replyTo);
        }

        return $msg;
    }

    protected function resolveMessageId($result): string
    {
        return ($result instanceof SentMessage) ? $result->getMessageId() : '-1';
    }
}
