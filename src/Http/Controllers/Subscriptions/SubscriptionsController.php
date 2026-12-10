<?php

declare(strict_types=1);

namespace Sendportal\Base\Http\Controllers\Subscriptions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Sendportal\Base\Http\Controllers\Controller;
use Sendportal\Base\Http\Requests\SubscriptionToggleRequest;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Models\UnsubscribeEventType;
use Sendportal\Base\Repositories\Messages\MessageTenantRepositoryInterface;

class SubscriptionsController extends Controller
{
    /** @var MessageTenantRepositoryInterface */
    protected $messages;

    public function __construct(MessageTenantRepositoryInterface $messages)
    {
        $this->messages = $messages;
    }

    /**
     * Unsubscribe a subscriber.
     */
    public function unsubscribe(string $messageHash): View
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $messageHash)) {
            abort(403, 'Invalid message hash format');
        }

        $message = Message::with('subscriber')->where('hash', $messageHash)->first();
        if (!$message) {
            abort(403, 'Message not found'); // 403 Forbidden
        }

        return view('sendportal::subscriptions.unsubscribe', compact('message'));
    }

    /**
     * RFC 8058 one-click unsubscribe, POSTed by the mail client (Gmail/Yahoo "Unsubscribe").
     * Unsubscribes at once with no confirmation page. An earlier reason (bounce, complaint) is kept.
     */
    public function unsubscribeOneClick(string $messageHash): Response
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $messageHash)) {
            abort(404);
        }

        $message = Message::with('subscriber')->where('hash', $messageHash)->first();
        if (!$message || !$message->subscriber) {
            abort(404);
        }

        if (!$message->unsubscribed_at) {
            $message->unsubscribed_at = now();
            $message->save();
        }

        $subscriber = $message->subscriber;
        if (!$subscriber->unsubscribed_at) {
            $subscriber->unsubscribed_at = now();
            $subscriber->unsubscribe_event_id = UnsubscribeEventType::MANUAL_BY_SUBSCRIBER;
            $subscriber->save();
        }

        return response(__('You have been successfully removed from the mailing list.'), 200);
    }

    /**
     * Subscribe a subscriber.
     */
    public function subscribe(string $messageHash): View
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $messageHash)) {
            abort(400, 'Invalid message hash format');
        }

        $message = Message::with('subscriber')->where('hash', $messageHash)->first();

        return view('sendportal::subscriptions.subscribe', compact('message'));
    }

    /**
     * Toggle subscriber subscription state.
     */
    public function update(SubscriptionToggleRequest $request, string $messageHash): RedirectResponse
    {
        $message = Message::where('hash', $messageHash)->first();
        $subscriber = $message->subscriber;

        $unsubscribed = (bool)$request->get('unsubscribed');

        if ($unsubscribed) {
            $message->unsubscribed_at = now();
            $message->save();

            $subscriber->unsubscribed_at = now();
            $subscriber->unsubscribe_event_id = UnsubscribeEventType::MANUAL_BY_SUBSCRIBER;
            $subscriber->save();

            return redirect()->route('sendportal.subscriptions.subscribe', $message->hash)
                ->with('success', __('You have been successfully removed from the mailing list.'));
        }

        $message->unsubscribed_at = null;
        $message->save();

        $subscriber->unsubscribed_at = null;
        $subscriber->unsubscribe_event_id = null;
        $subscriber->save();

        return redirect()->route('sendportal.subscriptions.unsubscribe', $message->hash)
            ->with('success', __('You have been added to the mailing list.'));
    }
}
