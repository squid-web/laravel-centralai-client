# Laravel client for Central AI

A small Laravel client for a Central AI gateway (`/api/v1`): free text, ready-made use cases, images, image tools, batches, file uploads and signed webhooks, behind one class.

The package contains no endpoint or credentials: you point it at your own gateway with environment variables.

## Installation

```bash
composer require squid-web/laravel-centralai-client
```

If the package is not on Packagist (yet), add the repository first:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/squid-web/laravel-centralai-client" }
]
```

Then set these in `.env`:

```env
CENTRAL_AI_URL=https://<your-central-ai-host>/api/v1
CENTRAL_AI_TOKEN=
CENTRAL_AI_WEBHOOK_SECRET=
# CENTRAL_AI_TIMEOUT=30
```

Optionally publish the config file:

```bash
php artisan vendor:publish --tag=central-ai-config
```

## Usage

```php
use SquidWeb\CentralAi\Facades\CentralAi;

// A use case, waiting briefly for the answer (at most 25 s)
$job = CentralAi::task('seo-meta', ['content' => $page->body, 'brand' => 'My site'], [
    'wait' => 20,
    'tags' => ['seo'],
    'idempotency_key' => 'page-'.$page->id.'-seo',
]);

if ($job->succeeded()) {
    $meta = $job->json(); // title, meta_description, slug, h1, full_title
}

// Free text, or JSON with a json_schema option
$summary = CentralAi::text('Summarise this: …', ['tier' => 'fast', 'wait' => 20])->text();

// Let the model look at images: https URLs or file ids from upload(), at most 20
$face = CentralAi::text('Describe the face: shape, eyes, nose, mouth and hairline.', [
    'images' => [$photoUrl],
    'json_schema' => ['name' => 'face', 'schema' => [/* … */]],
    'tier' => 'fast',
    'wait' => 25,
])->json();

// Or mix text and images in one message, in the order the model should see them
use SquidWeb\CentralAi\Content;

$choice = CentralAi::text([['role' => 'user', 'content' => [
    Content::text('Blog: "The best air fryers". Photo 1:'),
    Content::image($url1, 'low'),
    Content::text('Photo 2:'),
    Content::image($url2, 'low'),
]]], ['system' => 'Pick the photo that fits best.', 'json_schema' => [/* … */], 'tier' => 'fast', 'wait' => 20])->json();

// Asynchronous: get the result via your webhook, or poll from a queued job
$job = CentralAi::task('article-write', ['topic' => 'Cycling in Utrecht'], ['webhook_url' => route('webhooks.central-ai')]);
$job = CentralAi::wait($job, timeout: 300)->throw();

// Images and tools
$upload = CentralAi::upload(storage_path('photo.jpg'));
$urls = CentralAi::tool('four-panel', ['photo' => [$upload['id']], 'preset' => 'pop-art'], ['wait' => 25])->imageUrls();

// Batches: half price, finished within 24 hours
$batch = CentralAi::batch($items, ['use_case' => 'product-description', 'webhook_url' => route('webhooks.central-ai')]);
```

Options accepted by every job: `tier`, `model`, `effort`, `tags`, `metadata`, `webhook_url`, `wait`, `mode` (`realtime` or `batch`) and `idempotency_key` (sent as the `Idempotency-Key` header). `null` options are left out.

With images, a tier only picks models that read them (`supports_images_input` in `CentralAi::models()`); if none can, the request fails with `model_cannot_use_images`. `detail` (`low`, `high`, `auto`) only matters for OpenAI models. In batch mode a job with images runs realtime.

API errors throw a `SquidWeb\CentralAi\CentralAiException` with `errorCode` (for example `budget_exceeded`, `model_not_allowed`, `invalid_request`), `status` and `details`.

The full list of use cases, tools and models is available from your gateway: `CentralAi::tasks()`, `CentralAi::tools()` and `CentralAi::models()`.

## Webhooks

Webhooks carry an `X-CAI-Signature: t=<unix>,v1=<hex>` header, an HMAC-SHA256 of `"<t>.<body>"` with the client's webhook secret. Messages older than five minutes are rejected.

```php
use Illuminate\Http\Request;
use SquidWeb\CentralAi\Job;
use SquidWeb\CentralAi\Webhook;

Route::post('/webhooks/central-ai', function (Request $request) {
    $payload = Webhook::verify($request); // throws on an invalid signature

    if (isset($payload['job'])) {
        $job = new Job($payload['job']);
        // $job->metadata(), $job->json(), $job->imageUrls() …
    }

    return response()->noContent();
})->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
```

## Testing

```bash
composer install
composer test
```

## License

MIT
