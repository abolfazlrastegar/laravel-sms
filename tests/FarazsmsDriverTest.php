<?php

namespace Tests;

use Abolfazlrastegar\LaravelSms\Exceptions\SmsException;
use Abolfazlrastegar\LaravelSms\Exceptions\UnsupportedFeatureException;
use Abolfazlrastegar\LaravelSms\Facades\Sms;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class FarazsmsDriverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sms.drivers.Farazsms.key' => 'test-key',
            'sms.drivers.Farazsms.line_number' => '30001234',
            'sms.drivers.Farazsms.number_format' => 'english',
        ]);
    }

    public function test_simple_sms_sends_official_payload_and_api_key_header()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => ['id' => 101],
                'message' => '',
            ], 201),
        ]);

        $result = Sms::make('farazsms')
            ->mobile('09123456789')
            ->message('Your message')
            ->sendMessages();

        $this->assertSame('success', $result['status']);
        $this->assertSame(101, $result['data']['id']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
                && $request->hasHeader('Api-Key', 'test-key')
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('Content-Type', 'application/json')
                && $request['text'] === 'Your message'
                && $request['recipients'] === ['09123456789']
                && $request['line_number'] === '30001234'
                && $request['number_format'] === 'english';
        });
    }

    public function test_simple_sms_accepts_multiple_recipients_and_param_overrides()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => ['id' => 102],
                'message' => '',
            ], 201),
        ]);

        Sms::make('farazsms')
            ->mobile(['09123456789', '09123456780'])
            ->message('Bulk message')
            ->params([
                'line_number' => '90008361',
                'number_format' => 'persian',
                'schedule' => '2026-12-21 10:00:00',
            ])
            ->sendMessages();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
                && $request['recipients'] === ['09123456789', '09123456780']
                && $request['line_number'] === '90008361'
                && $request['number_format'] === 'persian'
                && $request['schedule'] === '2026-12-21 10:00:00';
        });
    }

    public function test_pattern_sms_sends_template_code_and_attributes()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => ['id' => 201],
                'message' => '',
            ], 201),
        ]);

        $result = Sms::make('farazsms')
            ->mobile('09123456789')
            ->template('PATTERN_CODE')
            ->params(['var1' => '123456', 'var2' => 'order'])
            ->sendVerifyCode();

        $this->assertSame('success', $result['status']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/pattern'
                && $request->hasHeader('Api-Key', 'test-key')
                && $request['code'] === 'PATTERN_CODE'
                && $request['recipient'] === '09123456789'
                && $request['attributes'] === ['var1' => '123456', 'var2' => 'order']
                && $request['line_number'] === '30001234'
                && $request['number_format'] === 'english';
        });
    }

    public function test_pattern_sms_accepts_nested_attributes()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => ['id' => 202],
                'message' => '',
            ], 201),
        ]);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->template('OTPCODE')
            ->params([
                'attributes' => ['code' => '654321'],
                'line_number' => '50002178584000',
            ])
            ->sendVerifyCode();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/pattern'
                && $request['code'] === 'OTPCODE'
                && $request['attributes'] === ['code' => '654321']
                && $request['line_number'] === '50002178584000';
        });
    }

    public function test_group_sms_with_identical_messages_uses_simple_endpoint()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => ['id' => 301],
                'message' => '',
            ], 201),
        ]);

        Sms::make('farazsms')
            ->mobile(['09123456789', '09123456780'])
            ->message(['Same text', 'Same text'])
            ->sendMessageGroup();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
                && $request['text'] === 'Same text'
                && $request['recipients'] === ['09123456789', '09123456780'];
        });
    }

    public function test_group_sms_with_distinct_messages_uses_peer_to_peer_endpoint()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'success',
                'data' => [['id' => 401], ['id' => 402]],
                'message' => '',
            ], 201),
        ]);

        Sms::make('farazsms')
            ->mobile(['09123456789', '09123456780'])
            ->message(['Message one', 'Message two'])
            ->sendMessageGroup();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/peer-to-peer'
                && $request['line_number'] === '30001234'
                && $request['number_format'] === 'english'
                && $request['peers'] === [
                    ['text' => 'Message one', 'recipients' => ['09123456789']],
                    ['text' => 'Message two', 'recipients' => ['09123456780']],
                ];
        });
    }

    public function test_validation_errors_are_not_returned_as_success()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'error',
                'message' => 'The line number field is required.',
                'data' => [
                    'line_number' => ['The line number field is required.'],
                ],
            ], 422),
        ]);

        $this->expectException(SmsException::class);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->message('Your message')
            ->sendMessages();
    }

    public function test_unauthorized_api_errors_are_not_returned_as_success()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response([
                'status' => 'error',
                'data' => null,
                'message' => 'Unauthorized',
            ], 401),
        ]);

        $this->expectException(SmsException::class);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->template('PATTERN_CODE')
            ->params(['var1' => '123456'])
            ->sendVerifyCode();
    }

    public function test_invalid_json_response_is_rejected()
    {
        Http::fake([
            'api.iranpayamak.com/*' => Http::response('not-json', 201),
        ]);

        $this->expectException(SmsException::class);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->message('Your message')
            ->sendMessages();
    }

    public function test_missing_api_key_is_rejected_before_http_request()
    {
        config(['sms.drivers.Farazsms.key' => '']);
        Http::fake();

        $this->expectException(SmsException::class);

        try {
            Sms::make('farazsms')
                ->mobile('09123456789')
                ->message('Your message')
                ->sendMessages();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_missing_line_number_is_rejected_before_http_request()
    {
        config(['sms.drivers.Farazsms.line_number' => '']);
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        try {
            Sms::make('farazsms')
                ->mobile('09123456789')
                ->message('Your message')
                ->sendMessages();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_invalid_number_format_is_rejected()
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->message('Your message')
            ->params(['number_format' => 'en'])
            ->sendMessages();
    }

    public function test_voice_call_is_rejected_for_farazsms()
    {
        $this->expectException(UnsupportedFeatureException::class);

        Sms::make('farazsms')
            ->mobile('09123456789')
            ->message('Hello')
            ->voiceCall();
    }
}
