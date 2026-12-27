<?php

namespace Tests\Feature;

use App\Services\Bus;
use App\Services\HimRegistrationReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HnRegistrationReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withSession(['actor' => 'test', 'role' => 'admin']);
    }

    private function profile(array $extra = []): array
    {
        return $extra + [
            'kind' => 'thai', 'name' => 'สมชาย ใจดี', 'dob' => '1990-01-01', 'purpose' => 'existing',
            'document' => '1234567890123', 'country' => '', 'guardian' => '', 'additional' => '',
        ];
    }

    private function inject(string $ref, array $profile, int $version = 1): void
    {
        $id = (string) Str::uuid();
        Bus::consume(['events' => [[
            'id' => $id, 'key' => $id, 'aggregate' => $ref, 'correlation' => $ref,
            'type' => 'HN_REGISTRATION_REQUEST', 'schema' => '4.0', 'time' => time(), 'version' => $version,
            'source' => 'cloud', 'payload' => $profile,
        ]], 'ack' => []]);
    }

    private function service(array $matches): HimRegistrationReview
    {
        return new class($matches) extends HimRegistrationReview
        {
            public function __construct(private array $matches) {}

            public function candidates(array $profile): array
            {
                return ['matches' => $this->matches, 'ambiguous' => false];
            }
        };
    }

    private function httpStatus(callable $fn): int
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HttpException');
    }

    public function test_live_review_approves_with_candidate_hn_and_emits_cloud_result(): void
    {
        $ref = (string) Str::uuid();
        $this->inject($ref, $this->profile());
        $svc = $this->service([['hn' => '0001234', 'fullname' => 'นาย สมชาย ใจดี', 'dob' => '1990-01-01']]);

        $list = $svc->all();
        $this->assertCount(1, $list);
        $this->assertSame('pending', $list[0]['status']);
        $this->assertSame('สมชาย ใจดี', $list[0]['profile']['name']);
        $this->assertSame('0001234', $list[0]['candidates']['matches'][0]['hn']);

        // HN that is not a 251 candidate is refused; identity confirmation is required.
        $this->assertSame(422, $this->httpStatus(fn () => $svc->decide($ref, ['status' => 'approved', 'version' => 1, 'hn' => '9999999', 'verified' => true, 'reason' => 'ok'])));
        $this->assertSame(422, $this->httpStatus(fn () => $svc->decide($ref, ['status' => 'approved', 'version' => 1, 'hn' => '0001234', 'verified' => false, 'reason' => 'ok'])));
        $this->assertSame('pending', DB::table('reviews')->where('id', $ref)->value('status'));

        $result = $svc->decide($ref, ['status' => 'approved', 'version' => 1, 'hn' => '0001234', 'verified' => true, 'reason' => 'ตรวจบัตรแล้ว']);
        $this->assertSame(['status' => 'approved', 'version' => 2], $result);
        $row = DB::table('reviews')->where('id', $ref)->first();
        $this->assertSame('approved', $row->status);
        $this->assertSame(2, (int) $row->version);
        $this->assertSame('0001234', \Illuminate\Support\Facades\Crypt::decryptString($row->hn));
        $this->assertNotNull($row->identity);
        $this->assertDatabaseCount('review_log', 1);
        $this->assertSame('test', DB::table('review_log')->value('actor'));
        $event = decrypt(DB::table('outbox')->value('body'));
        $this->assertSame('HN_REGISTRATION_RESULT', $event['type']);
        $this->assertSame('approved', $event['payload']['status']);
        $this->assertSame('0001234', $event['payload']['hn']);

        // A decided request cannot be decided again; the same document cannot be approved twice.
        $this->assertSame(409, $this->httpStatus(fn () => $svc->decide($ref, ['status' => 'rejected', 'version' => 2, 'reason' => 'x'])));
        $other = (string) Str::uuid();
        $this->inject($other, $this->profile());
        $this->assertSame(409, $this->httpStatus(fn () => $svc->decide($other, ['status' => 'approved', 'version' => 1, 'hn' => '0001234', 'verified' => true, 'reason' => 'ok'])));
    }

    public function test_more_information_round_trip_resets_request_to_pending_then_approves_new_hn(): void
    {
        $ref = (string) Str::uuid();
        $this->inject($ref, $this->profile(['kind' => 'passport', 'country' => 'TH', 'document' => 'P-0001', 'purpose' => 'new']));
        $svc = $this->service([]);

        $this->assertSame(422, $this->httpStatus(fn () => $svc->decide($ref, ['status' => 'more', 'version' => 1])));
        $this->assertSame(['status' => 'more', 'version' => 2], $svc->decide($ref, ['status' => 'more', 'version' => 1, 'reason' => 'ขอสำเนาหน้าบัตร']));
        $this->assertSame('more', DB::table('reviews')->where('id', $ref)->value('status'));

        // The patient answers from the cloud portal: a new HN_REGISTRATION_REQUEST version arrives.
        $this->inject($ref, $this->profile(['kind' => 'passport', 'country' => 'TH', 'document' => 'P-0001', 'purpose' => 'new', 'additional' => 'แนบสำเนาแล้ว']), 2);
        $row = DB::table('reviews')->where('id', $ref)->first();
        $this->assertSame('pending', $row->status);
        $this->assertSame(3, (int) $row->version);

        // No 251 candidate: staff may approve only after medical records issued an HN in HIMPRO.
        $out = $svc->decide($ref, ['status' => 'approved', 'version' => 3, 'hn' => 'NEW-0001', 'verified' => true, 'reason' => 'ออก HN ที่เวชระเบียนแล้ว']);
        $this->assertSame('approved', $out['status']);
        $this->assertSame('NEW-0001', \Illuminate\Support\Facades\Crypt::decryptString(DB::table('reviews')->where('id', $ref)->value('hn')));
        $events = DB::table('outbox')->orderBy('id')->get()->map(fn ($e) => decrypt($e->body)['type'])->all();
        $this->assertSame(['HN_REGISTRATION_STATUS', 'HN_REGISTRATION_RESULT'], $events);
    }

    public function test_documentless_request_cannot_be_approved_online(): void
    {
        $ref = (string) Str::uuid();
        $this->inject($ref, $this->profile(['kind' => 'none', 'document' => '', 'name' => 'ไม่ทราบชื่อ']));
        $svc = $this->service([]);
        $this->assertSame(409, $this->httpStatus(fn () => $svc->decide($ref, ['status' => 'approved', 'version' => 1, 'hn' => 'X-1', 'verified' => true, 'reason' => 'ok'])));
        $this->assertSame('pending', DB::table('reviews')->where('id', $ref)->value('status'));
    }

    public function test_sync_uses_the_https_cloud_api_and_rejects_plain_http_remote(): void
    {
        $key = str_repeat('k', 64);
        config(['flow.sync_enabled' => true, 'flow.cloud_url' => 'https://vps.example.test', 'flow.key' => $key]);
        Http::fake(function ($request) use ($key) {
            $sent = json_decode($request->body(), true);
            $raw = json_encode(['nonce' => (string) Str::uuid(), 'time' => time(), 'ack' => [], 'events' => []]);
            $signature = hash_hmac('sha256', $sent['nonce']."\n".$raw, $key);

            return Http::response($raw, 200, ['Content-Type' => 'application/json', 'X-Signature' => $signature]);
        });

        $stats = Bus::sync();
        $this->assertSame(0, $stats['pending']);
        Http::assertSent(function ($request) use ($key) {
            $body = $request->body();
            $expected = hash_hmac('sha256', "request\n".$body, $key);

            return $request->url() === 'https://vps.example.test/api/v1/sync/exchange'
                && $request->method() === 'POST'
                && hash_equals($expected, $request->header('X-Signature')[0] ?? '');
        });

        config(['flow.cloud_url' => 'http://vps.example.test']);
        $this->assertSame(503, $this->httpStatus(fn () => Bus::sync()));
    }
}
