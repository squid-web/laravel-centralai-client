<?php

namespace SquidWeb\CentralAi\Tests;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use SquidWeb\CentralAi\CentralAi as Client;
use SquidWeb\CentralAi\CentralAiException;
use SquidWeb\CentralAi\Content;
use SquidWeb\CentralAi\Facades\CentralAi;
use SquidWeb\CentralAi\Job;
use SquidWeb\CentralAi\Webhook;

class CentralAiTest extends TestCase
{
    public function test_a_task_with_options_and_an_idempotency_key(): void
    {
        Http::fake(['ai.test/api/v1/tasks/seo-meta' => Http::response(['id' => 'job_1', 'status' => 'succeeded', 'output' => ['title' => 'Fietsen'], 'cost_usd' => 0.001], 202)]);

        $job = CentralAi::task('seo-meta', ['content' => 'Over fietsen'], ['tier' => 'fast', 'wait' => 20, 'tags' => ['seo'], 'idempotency_key' => 'pagina-1', 'profile' => null]);

        $this->assertTrue($job->succeeded());
        $this->assertSame(['title' => 'Fietsen'], $job->json());
        $this->assertSame(0.001, $job->costUsd());
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://ai.test/api/v1/tasks/seo-meta'
            && $r->hasHeader('Authorization', 'Bearer cai_dev_test')
            && $r->hasHeader('Idempotency-Key', 'pagina-1')
            && $r->data() === ['input' => ['content' => 'Over fietsen'], 'tier' => 'fast', 'wait' => 20, 'tags' => ['seo']]);
    }

    public function test_text_messages_and_tool_images(): void
    {
        Http::fake([
            'ai.test/api/v1/text' => Http::response(['id' => 'job_2', 'status' => 'succeeded', 'output' => ['text' => 'Hoi', 'json' => null]], 200),
            'ai.test/api/v1/tools/*' => Http::response(['id' => 'job_3', 'status' => 'succeeded', 'output' => ['images' => [['url' => 'https://cdn.test/a.png']]]], 200),
        ]);

        $this->assertSame('Hoi', CentralAi::text([['role' => 'user', 'content' => 'Hallo']])->text());
        $this->assertSame(['https://cdn.test/a.png'], CentralAi::tool('travel-poster', ['place' => 'Lissabon'])->imageUrls());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/text') && $r['messages'][0]['content'] === 'Hallo');
    }

    public function test_messages_with_image_parts_are_sent_unchanged(): void
    {
        Http::fake(['ai.test/api/v1/text' => Http::response(['id' => 'job_4', 'status' => 'succeeded', 'output' => ['text' => '', 'json' => ['choice' => 2]]], 200)]);
        $messages = [['role' => 'user', 'content' => [
            Content::text('Photo 1:'),
            Content::image('https://images.test/1.jpg', 'low'),
            Content::text('Photo 2:'),
            Content::image('01JFILE'),
            ['type' => 'image', 'url' => 'https://images.test/3.jpg', 'detail' => 'high'],
        ]]];

        $this->assertSame(['choice' => 2], CentralAi::text($messages, ['tier' => 'fast', 'images' => null])->json());
        Http::assertSent(fn (HttpRequest $r) => $r->data() === ['messages' => [['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => 'Photo 1:'],
            ['type' => 'image', 'url' => 'https://images.test/1.jpg', 'detail' => 'low'],
            ['type' => 'text', 'text' => 'Photo 2:'],
            ['type' => 'image', 'file_id' => '01JFILE'],
            ['type' => 'image', 'url' => 'https://images.test/3.jpg', 'detail' => 'high'],
        ]]], 'tier' => 'fast']);
    }

    public function test_api_errors_become_exceptions_with_a_code(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'budget_exceeded', 'message' => 'Op.']], 402)]);

        try {
            CentralAi::text('x');
            $this->fail('No exception thrown.');
        } catch (CentralAiException $e) {
            $this->assertSame('budget_exceeded', $e->errorCode);
            $this->assertSame(402, $e->status);
        }

        $this->expectExceptionMessage('Stuk');
        (new Job(['id' => 'job_9', 'status' => 'failed', 'error' => ['code' => 'provider_error', 'message' => 'Stuk']]))->throw();
    }

    public function test_missing_configuration_is_reported(): void
    {
        config(['central-ai.token' => null]);
        $this->app->forgetInstance(Client::class);
        CentralAi::clearResolvedInstances();

        $this->expectExceptionMessage('CENTRAL_AI_TOKEN');
        CentralAi::text('x');
    }

    public function test_wait_polls_until_the_job_is_finished(): void
    {
        Http::fakeSequence('ai.test/api/v1/jobs/*')
            ->push(['id' => 'job_4', 'status' => 'running'])
            ->push(['id' => 'job_4', 'status' => 'succeeded', 'output' => ['text' => 'Klaar', 'json' => null]]);

        $job = CentralAi::wait(new Job(['id' => 'job_4', 'status' => 'queued']), 5, 0.01);

        $this->assertSame('Klaar', $job->text());
        Http::assertSentCount(2);
    }

    public function test_webhook_signatures(): void
    {
        $body = json_encode(['event' => 'job.succeeded', 'job' => ['id' => 'job_5', 'status' => 'succeeded']]);
        $t = time();
        $header = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_test');
        $verzoek = Request::create('/webhook', 'POST', server: ['HTTP_X_CAI_SIGNATURE' => $header], content: $body);

        $this->assertSame('job.succeeded', Webhook::verify($verzoek)['event']);
        $this->assertFalse(Webhook::isValid('whsec_test', $body, $header, $t + Webhook::TOLERANCE_SECONDS + 1));

        $this->expectException(CentralAiException::class);
        Webhook::verify($verzoek, 'other-secret');
    }
}
