<?php

declare(strict_types=1);

use Sentry\Breadcrumb;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\State\Hub;
use Sentry\State\Scope;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * Sends one error through a Sentry client built from config/sentry.php's callbacks and
 * returns the payload that would have left the server.
 */
function sentPayload(Closure $capture): string
{
    $transport = new class implements TransportInterface
    {
        public ?Event $event = null;

        public function send(Event $event): Result
        {
            $this->event = $event;

            return new Result(ResultStatus::success(), $event);
        }

        public function close(?int $timeout = null): Result
        {
            return new Result(ResultStatus::success());
        }
    };

    $client = ClientBuilder::create([
        'dsn' => 'https://public@o0.ingest.sentry.io/1',
        'send_default_pii' => config('sentry.send_default_pii'),
        'before_send' => config('sentry.before_send'),
        'before_breadcrumb' => config('sentry.before_breadcrumb'),
        // The frames' source lines would be this test's own code, secrets included.
        'data_collection' => [...config('sentry.data_collection'), 'frame_context_lines' => 0],
        'default_integrations' => false,
    ])->setTransport($transport)->getClient();

    // Current, so the app's globally registered integrations defer to this client's options.
    $appHub = SentrySdk::getCurrentHub();
    $hub = SentrySdk::setCurrentHub(new Hub($client));

    try {
        $capture($hub);
    } finally {
        SentrySdk::setCurrentHub($appHub);
    }

    expect($transport->event)->not->toBeNull();

    return new PayloadSerializer($client->getOptions())->serialize($transport->event);
}

it('sends no tokens, passwords or passenger data to Sentry', function (): void {
    $payload = sentPayload(function (Hub $hub): void {
        $hub->configureScope(function (Scope $scope): void {
            $scope->addEventProcessor(function (Event $event): Event {
                $event->setRequest([
                    'url' => 'https://app.test/invitation/invite-secret-token?signature=signed-secret',
                    'method' => 'POST',
                    'headers' => ['Authorization' => ['Bearer 7|sanctum-secret-token'], 'Cookie' => ['laravel_session=session-secret'], 'Accept' => ['application/json']],
                    'data' => ['password' => 'hunter2-password', 'records' => [['hire' => ['passengers' => [['name' => 'Passenger Secret']]]]]],
                ]);

                return $event;
            });
            $scope->setExtra('agreement_grant_token', 'grant-secret-token');
            $scope->setContext('hire', ['ref' => 'H1699', 'booker' => ['name' => 'Booker Secret', 'phone' => '+4512345678']]);
            $scope->setUser(['id' => 7, 'email' => 'person@example.test', 'ip_address' => '10.0.0.1']);
        });
        $hub->addBreadcrumb(new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_HTTP, 'http', 'GET https://restapi.e-conomic.com/customers?filter=email$eq:client@example.test', ['X-AgreementGrantToken' => 'grant-secret-token']));
        $hub->captureException(new RuntimeException('Bearer abc.def-secret rejected for driver@example.test, call +45 12 34 56 78'));
    });

    expect($payload)
        ->not->toContain('sanctum-secret-token')
        ->not->toContain('session-secret')
        ->not->toContain('hunter2-password')
        ->not->toContain('grant-secret-token')
        ->not->toContain('abc.def-secret')
        ->not->toContain('Passenger Secret')
        ->not->toContain('Booker Secret')
        ->not->toContain('+4512345678')
        ->not->toContain('12 34 56 78')
        ->not->toContain('@example.test')
        ->not->toContain('10.0.0.1')
        ->not->toContain('invite-secret-token')
        ->not->toContain('signed-secret')
        ->toContain('H1699')
        ->toContain('"Accept":["application\\/json"]');
});

it('sends nothing without a DSN', function (): void {
    expect(app('sentry')->getClient()?->getOptions()->getDsn())->toBeNull();
});
