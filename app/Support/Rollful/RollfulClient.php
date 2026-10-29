<?php

namespace App\Support\Rollful;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class RollfulClient {
    public function __construct(
        private readonly ?string $baseUrl = null,
        private readonly ?int $timeout = null,
    ) {}

    /**
     * POST /v1/roll
     *
     * @param  array{formula: string, advantage?: string, ...}  $roll
     */
    public function roll(array $roll): RollfulResult {
        if (! isset($roll['formula']) || ! is_string($roll['formula']) || $roll['formula'] === '') {
            throw new RollfulException('Rollful roll requires a non-empty formula.');
        }

        $payload = $this->postJson('/v1/roll', $roll);

        return RollfulResult::fromArray($payload);
    }

    /**
     * POST /v1/roll/batch
     *
     * @param  list<array{formula: string, advantage?: string, ...}>  $rolls
     * @return list<RollfulResult>
     */
    public function rollBatch(array $rolls): array {
        if ($rolls === []) {
            return [];
        }

        foreach ($rolls as $index => $roll) {
            if (! isset($roll['formula']) || ! is_string($roll['formula']) || $roll['formula'] === '') {
                throw new RollfulException("Rollful batch roll at index {$index} requires a non-empty formula.");
            }
        }

        $payload = $this->postJson('/v1/roll/batch', ['rolls' => array_values($rolls)]);
        $results = $payload['rolls'] ?? null;

        if (! is_array($results)) {
            throw new RollfulException('Rollful batch response is missing a rolls array.');
        }

        if (count($results) !== count($rolls)) {
            throw new RollfulException(sprintf(
                'Rollful batch returned %d result(s) for %d roll(s).',
                count($results),
                count($rolls),
            ));
        }

        return array_map(
            static fn (mixed $result): RollfulResult => RollfulResult::fromArray(
                is_array($result) ? $result : [],
            ),
            array_values($results),
        );
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $body): array {
        $baseUrl = rtrim($this->baseUrl ?? (string) config('rollful.base_url'), '/');
        $timeout = $this->timeout ?? (int) config('rollful.timeout', 10);

        try {
            $response = Http::baseUrl($baseUrl)
                ->timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post($path, $body)
                ->throw();
        } catch (ConnectionException $exception) {
            throw new RollfulException('Failed to reach the Rollful API.', previous: $exception);
        } catch (RequestException $exception) {
            $message = $exception->response->json('error.message')
                ?? $exception->response->body()
                ?: $exception->getMessage();

            throw new RollfulException(
                'Rollful API request failed: '.(is_string($message) ? $message : $exception->getMessage()),
                previous: $exception,
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new RollfulException('Rollful API returned a non-JSON response.');
        }

        return $json;
    }
}
