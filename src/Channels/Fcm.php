<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;
use RuntimeException;

class Fcm extends Channel
{
    private ?array $account = null;

    /**
     * @param  array|string|null  $credentials  Service account JSON, as an array or a file path.
     */
    public function __construct(
        private readonly array|string|null $credentials,
        private readonly string|array|null $tokens = null,
        private readonly ?string $topic = null,
    ) {}

    public function configured(): bool
    {
        return filled($this->credentials) && (filled($this->tokens) || filled($this->topic));
    }

    protected function deliver(Notification $notification): Result
    {
        $account = $this->account();
        $token = $this->accessToken($account);

        $targets = array_map(fn ($value) => ['token' => $value], $this->list($this->tokens));

        if (filled($this->topic)) {
            $targets[] = ['topic' => $this->topic];
        }

        $result = new Result(Outcome::Rejected, message: 'no target');

        foreach ($targets as $target) {
            $result = Result::fromResponse($this->http()->withToken($token)->post(
                "https://fcm.googleapis.com/v1/projects/{$account['project_id']}/messages:send",
                ['message' => $target + [
                    'notification' => array_filter([
                        'title' => Str::limit($notification->title, 150),
                        'body' => $notification->body === null ? null : Str::limit(Text::plain($notification->body), 1000),
                    ]),
                    'data' => array_filter([
                        'id' => $notification->id,
                        'level' => $notification->level->value,
                        'url' => $notification->url,
                    ]),
                ]],
            ));

            if ($result->shouldRetry()) {
                break;
            }
        }

        return $result;
    }

    private function account(): array
    {
        if ($this->account !== null) {
            return $this->account;
        }

        $account = is_array($this->credentials)
            ? $this->credentials
            : json_decode((string) file_get_contents($this->credentials), true);

        if (! isset($account['project_id'], $account['client_email'], $account['private_key'])) {
            throw new RuntimeException('Invalid FCM service account credentials.');
        }

        return $this->account = $account;
    }

    private function accessToken(array $account): string
    {
        $key = 'notifier:fcm:'.sha1($account['client_email']);

        if ($cached = rescue(fn () => Cache::get($key), null, false)) {
            return $cached;
        }

        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
        $now = time();

        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM access token request.');
        }

        $response = $this->http()->asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '='),
        ]);

        $token = $response->json('access_token');

        if (! is_string($token)) {
            throw new RuntimeException('FCM authentication failed: HTTP '.$response->status());
        }

        rescue(fn () => Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 300)), null, false);

        return $token;
    }
}
