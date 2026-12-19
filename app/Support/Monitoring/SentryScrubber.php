<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\Logs\Log;

/**
 * Sentry's before_send, before_send_transaction, before_breadcrumb and before_send_log hooks
 * (config/sentry.php): nothing secret or personal leaves for Sentry. Plain [class, method]
 * callables, so config:cache keeps working.
 */
final class SentryScrubber
{
    private const array DROPPED_HEADERS = ['authorization', 'cookie', 'set-cookie', 'x-xsrf-token', 'x-csrf-token', 'proxy-authorization'];

    public static function beforeSend(Event $event): Event
    {
        $event->setRequest(self::request($event->getRequest()));
        $event->setExtra(Scrubber::array($event->getExtra()));
        $event->setTags(array_map(Scrubber::string(...), $event->getTags()));

        foreach ($event->getContexts() as $name => $data) {
            $event->setContext((string) $name, Scrubber::array($data));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(Scrubber::string($exception->getValue()));

            // A frame's arguments can be anything the call was given: a hire, a token.
            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        foreach ($event->getStacktrace()?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }

        if ($event->getMessage() !== null) {
            $event->setMessage(Scrubber::string($event->getMessage()));
        }

        $event->setBreadcrumb(array_map(self::beforeBreadcrumb(...), $event->getBreadcrumbs()));
        // No person in an error report: the id is enough to find them in the app.
        $user = $event->getUser();

        if ($user instanceof \Sentry\UserDataBag) {
            $user->setEmail(null);
            $user->setUsername(null);
            $user->setIpAddress(null);
        }

        return $event;
    }

    public static function beforeSendTransaction(Event $event): Event
    {
        $event = self::beforeSend($event);

        foreach ($event->getSpans() as $span) {
            // Outgoing calls carry filters in their query string (filter=email$eq:…).
            $description = $span->getDescription();

            if ($description !== null) {
                $span->setDescription(Scrubber::string((string) preg_replace('/\?.*$/', '?'.Scrubber::MARK, $description)));
            }

            $span->setData(Scrubber::array(self::withoutQuery($span->getData())));
        }

        return $event;
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $scrubbed = $breadcrumb->getMessage() === null ? $breadcrumb : $breadcrumb->withMessage(Scrubber::string($breadcrumb->getMessage()));

        foreach (self::withoutQuery($breadcrumb->getMetadata()) as $name => $value) {
            $scrubbed = $scrubbed->withMetadata((string) $name, Scrubber::value($value, $name));
        }

        return $scrubbed;
    }

    public static function beforeSendLog(Log $log): Log
    {
        $log->setBody(Scrubber::string($log->getBody()));

        foreach ($log->attributes()->all() as $key => $attribute) {
            if (Scrubber::isSensitiveKey($key)) {
                $log->attributes()->set($key, Scrubber::MARK);
            } elseif (is_string($attribute->getValue())) {
                $log->attributes()->set($key, Scrubber::string($attribute->getValue()));
            }
        }

        return $log;
    }

    /**
     * @param  array<array-key, mixed>  $request
     * @return array<array-key, mixed>
     */
    private static function request(array $request): array
    {
        if (isset($request['headers']) && is_array($request['headers'])) {
            $request['headers'] = array_filter(
                $request['headers'],
                static fn (int|string $name): bool => ! in_array(strtolower((string) $name), self::DROPPED_HEADERS, true),
                ARRAY_FILTER_USE_KEY,
            );
        }

        unset($request['cookies']);

        // Strings lose emails and SQL values; keys such as data.password or data.payload go whole.
        return Scrubber::array($request);
    }

    /**
     * Breadcrumb and span data of outgoing HTTP calls: the query string goes.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function withoutQuery(array $data): array
    {
        foreach (['url', 'http.url', 'http.query', 'http.fragment'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = str_starts_with($key, 'http.q') || str_starts_with($key, 'http.f')
                    ? Scrubber::MARK
                    : (string) preg_replace('/\?.*$/', '?'.Scrubber::MARK, $data[$key]);
            }
        }

        return $data;
    }
}
