<?php

namespace SquidWeb\CentralAi;

/** A Central AI job, as returned by POST requests and GET /jobs/{id}. */
class Job
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public readonly string $id;

    public readonly string $status;

    /** @param array<string, mixed> $data */
    public function __construct(public readonly array $data)
    {
        $this->id = (string) ($data['id'] ?? '');
        $this->status = (string) ($data['status'] ?? self::QUEUED);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::SUCCEEDED, self::FAILED], true);
    }

    public function succeeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }

    public function failed(): bool
    {
        return $this->status === self::FAILED;
    }

    /** The output: {text, json, stop_reason} for /text, the object for a use case, {images} for images. */
    public function output(): ?array
    {
        return $this->data['output'] ?? null;
    }

    /** The text of a /text job. */
    public function text(): ?string
    {
        return $this->output()['text'] ?? null;
    }

    /** The JSON answer: the object for /text with a json_schema, the whole output for a use case. */
    public function json(): ?array
    {
        $output = $this->output();

        if ($output === null) {
            return null;
        }

        return array_key_exists('text', $output) && array_key_exists('json', $output) ? $output['json'] : $output;
    }

    /** @return list<string> the image URLs (/images and /tools) */
    public function imageUrls(): array
    {
        return array_values(array_map(fn ($b) => (string) $b['url'], $this->output()['images'] ?? []));
    }

    public function model(): ?string
    {
        return $this->data['model'] ?? null;
    }

    public function costUsd(): float
    {
        return (float) ($this->data['cost_usd'] ?? 0);
    }

    /** @return array{code: string, message: string}|null */
    public function error(): ?array
    {
        return $this->data['error'] ?? null;
    }

    public function metadata(): ?array
    {
        return $this->data['metadata'] ?? null;
    }

    /**
     * Throws a CentralAiException when the job failed; returns the job otherwise.
     *
     * @throws CentralAiException
     */
    public function throw(): static
    {
        if ($this->failed()) {
            $error = $this->error() ?? ['code' => 'job_failed', 'message' => 'The job failed.'];

            throw new CentralAiException((string) $error['code'], (string) $error['message'], 0, $this->data);
        }

        return $this;
    }
}
