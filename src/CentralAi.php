<?php

namespace SquidWeb\CentralAi;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * The Central AI client. Every method that starts a job returns a Job; with `wait`
 * (at most 25 s) it may already be finished, otherwise the result arrives at your
 * webhook, or through wait() or job().
 *
 * Options for every job: tier, model, effort, tags, metadata, webhook_url, wait,
 * mode (realtime or batch) and idempotency_key (sent as a header).
 */
class CentralAi
{
    public function __construct(
        private Factory $http,
        private string $url,
        private string $token,
        private int $timeout = 30,
    ) {}

    /**
     * POST /text: text or JSON. $input is a string, or a list of messages
     * ([['role' => 'user', 'content' => '…'], …]). The messages go to the gateway as they are.
     *
     * The model can look at images. A user message's `content` may then be a list of parts
     * in the order the model should see them (see Content::text() and Content::image()):
     * `{type: text, text}` and `{type: image, url | file_id, detail?}`. Or use the short
     * form: the `images` option (at most 20 https URLs or file ids from upload()) comes after
     * a string $input, or after the last user message. A tier then only picks models that
     * read images; if none can, the request fails with `model_cannot_use_images`. In batch
     * mode such a job runs realtime.
     *
     *     CentralAi::text('Describe the face.', ['images' => [$url], 'json_schema' => [...], 'tier' => 'fast', 'wait' => 25])->json();
     *
     * @param  string|list<array{role: string, content: string|list<array<string, string>>}>  $input
     * @param  array<string, mixed>  $options  also system, json_schema, max_output_tokens, images, tools, web_search
     */
    public function text(string|array $input, array $options = []): Job
    {
        $body = is_string($input) ? ['input' => $input] : ['messages' => $input];

        return $this->start('/text', $body, $options);
    }

    /**
     * POST /tasks/{use_case}: a ready-made task (product-description, classify, article-write, …).
     *
     * @param  array<string, mixed>  $options  also profile, cache, votes
     */
    public function task(string $useCase, array $input, array $options = []): Job
    {
        return $this->start('/tasks/'.rawurlencode($useCase), ['input' => $input], $options);
    }

    /**
     * POST /images: one image. Options: model (or an alias such as "photo"), size, quality
     * and images (file ids from upload() or https URLs).
     */
    public function image(string $prompt, array $options = []): Job
    {
        return $this->start('/images', ['prompt' => $prompt], $options);
    }

    /** POST /tools/{tool}: an image tool, e.g. travel-poster. */
    public function tool(string $tool, array $input, array $options = []): Job
    {
        return $this->start('/tools/'.rawurlencode($tool), ['input' => $input], $options);
    }

    public function job(string $id): Job
    {
        return new Job($this->send('get', '/jobs/'.rawurlencode($id)));
    }

    /**
     * Polls until the job is finished. Use this in a queued job, not in a web request.
     *
     * @throws CentralAiException when the job is still running after $timeout seconds
     */
    public function wait(Job|string $job, int $timeout = 120, float $interval = 2.0): Job
    {
        $job = is_string($job) ? $this->job($job) : $job;
        $tot = microtime(true) + $timeout;

        while (! $job->isFinished()) {
            if (microtime(true) >= $tot) {
                throw new CentralAiException('timeout', 'Job '.$job->id.' was not finished after '.$timeout.' seconds.');
            }

            usleep((int) ($interval * 1_000_000));
            $job = $this->job($job->id);
        }

        return $job;
    }

    /**
     * POST /batches: many items at once, in batch mode by default (half price, within
     * 24 hours). Each item: ['custom_id' => …, 'input' => …, 'metadata' => …]. Options:
     * use_case, profile, cache, system, json_schema, max_output_tokens and the job options.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed> the batch object
     */
    public function batch(array $items, array $options = []): array
    {
        [$body, $headers] = $this->options(['items' => $items], $options);

        return $this->send('post', '/batches', $body, $headers);
    }

    /** @return array<string, mixed> */
    public function batchStatus(string $id): array
    {
        return $this->send('get', '/batches/'.rawurlencode($id));
    }

    /** @return array<string, mixed> {data: [job, …], next_page_url, …} */
    public function batchItems(string $id, int $page = 1, int $perPage = 100, ?string $status = null): array
    {
        return $this->send('get', '/batches/'.rawurlencode($id).'/items', array_filter(['page' => $page, 'per_page' => $perPage, 'status' => $status]));
    }

    /**
     * POST /files: upload an input image; use its id in images or an image field.
     *
     * @return array<string, mixed> {id, mime, bytes, expires_at}
     */
    public function upload(string $path, ?string $filename = null): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new CentralAiException('file_not_found', 'Cannot read '.$path.'.');
        }

        return $this->handle(fn () => $this->request()->attach('file', $contents, $filename ?? basename($path))->post($this->endpoint('/files')));
    }

    /** @return array<string, mixed> */
    public function usage(array $query = []): array
    {
        return $this->send('get', '/usage', $query);
    }

    /** @return array<string, mixed> */
    public function models(): array
    {
        return $this->send('get', '/models');
    }

    /** @return array<string, mixed> */
    public function tasks(): array
    {
        return $this->send('get', '/tasks');
    }

    /** @return array<string, mixed> */
    public function tools(): array
    {
        return $this->send('get', '/tools');
    }

    // ---------------------------------------------------------------------------------

    private function start(string $path, array $body, array $options): Job
    {
        [$body, $headers] = $this->options($body, $options);

        return new Job($this->send('post', $path, $body, $headers, (int) ($body['wait'] ?? 0)));
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function options(array $body, array $options): array
    {
        $headers = [];

        if (isset($options['idempotency_key'])) {
            $headers['Idempotency-Key'] = (string) $options['idempotency_key'];
            unset($options['idempotency_key']);
        }

        return [$body + array_filter($options, fn ($v) => $v !== null), $headers];
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $data = [], array $headers = [], int $extraWait = 0): array
    {
        return $this->handle(fn () => $this->request($extraWait)->withHeaders($headers)->{$method}($this->endpoint($path), $data));
    }

    private function request(int $extraWait = 0): PendingRequest
    {
        if ($this->url === '' || $this->token === '') {
            throw new CentralAiException('not_configured', 'Set CENTRAL_AI_URL and CENTRAL_AI_TOKEN in your .env file.');
        }

        return $this->http->withToken($this->token)
            ->acceptJson()
            ->timeout($this->timeout + $extraWait)
            ->withUserAgent('central-ai-client/1');
    }

    private function endpoint(string $path): string
    {
        return rtrim($this->url, '/').$path;
    }

    /**
     * @param  \Closure(): Response  $request
     * @return array<string, mixed>
     */
    private function handle(\Closure $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new CentralAiException('connection_failed', 'Central AI is unreachable: '.$e->getMessage());
        }

        if ($response->failed()) {
            $error = $response->json('error');

            throw new CentralAiException(
                (string) ($error['code'] ?? 'http_'.$response->status()),
                (string) ($error['message'] ?? 'Central AI returned HTTP '.$response->status().'.'),
                $response->status(),
                is_array($error) ? $error : [],
            );
        }

        return (array) $response->json();
    }
}
