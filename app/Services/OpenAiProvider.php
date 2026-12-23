<?php

namespace App\Services;

use App\Models\AiSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiProvider
{
    /** @return array{content: array<string, mixed>, input_tokens: int|null, output_tokens: int|null} */
    public function request(AiSetting $settings, string $instruction, string $input): array
    {
        try {
            $started = hrtime(true);
            $response = $this->send($settings, $instruction, $input, $settings->timeout_seconds);
            if ($response->status() === 503) {
                $delay = $this->retryDelay($response);
                $remaining = $settings->timeout_seconds - (hrtime(true) - $started) / 1_000_000_000;
                if ($delay !== null && $remaining >= $delay + 1) {
                    usleep((int) ($delay * 1_000_000));
                    $remaining = $settings->timeout_seconds - (hrtime(true) - $started) / 1_000_000_000;
                    if ($remaining >= 1) {
                        $response = $this->send($settings, $instruction, $input, $remaining);
                    }
                }
            }
        } catch (ConnectionException) {
            throw new RuntimeException('Koneksi ke OpenAI gagal atau melebihi batas waktu.');
        }
        if (! $response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'OpenAI menolak kredensial atau akses model.',
                429 => 'Batas penggunaan OpenAI tercapai.',
                default => 'OpenAI tidak dapat menyelesaikan permintaan.',
            });
        }
        $raw = $response->json('choices.0.message.content');
        $content = is_string($raw) ? json_decode($raw, true, 32) : null;
        if (! is_array($content) || array_is_list($content)) {
            throw new RuntimeException('OpenAI tidak mengembalikan objek JSON yang valid.');
        }

        return [
            'content' => $content,
            'input_tokens' => $this->count($response->json('usage.prompt_tokens')),
            'output_tokens' => $this->count($response->json('usage.completion_tokens')),
        ];
    }

    private function send(AiSetting $settings, string $instruction, string $input, float $timeout): Response
    {
        return Http::withToken((string) $settings->api_key)->acceptJson()
            ->withoutRedirecting()->connectTimeout(min(5, $timeout))->timeout($timeout)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $settings->model,
                'store' => false,
                'max_completion_tokens' => $settings->max_output_tokens,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'developer', 'content' => $instruction],
                    ['role' => 'user', 'content' => $input],
                ],
            ]);
    }

    private function retryDelay(Response $response): ?float
    {
        $header = trim($response->header('Retry-After'));
        if ($header === '') {
            return 0.25;
        }
        if (! ctype_digit($header) || (int) $header > 2) {
            return null;
        }

        return (float) $header;
    }

    private function count(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }
}
