<?php

namespace Abolfazlrastegar\LaravelSms\Drivers;

use Abolfazlrastegar\LaravelSms\Exceptions\SmsException;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class Farazsms implements Message
{
    private function headers()
    {
        $key = config('sms.drivers.Farazsms.key');
        if (!is_string($key) || trim($key) === '') {
            throw new SmsException('Faraz SMS API key is not configured.');
        }

        return [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Api-Key' => $key,
        ];
    }

    private function request($endpoint, array $payload)
    {
        try {
            $response = Http::timeout((int) config('sms.timeout', 15))
                ->withHeaders($this->headers())
                ->post('https://api.iranpayamak.com/ws/v1/' . $endpoint, $payload);

            $response->throw();
            $data = $response->json();
            if (!is_array($data)) {
                throw new SmsException('Faraz SMS returned an invalid JSON response.');
            }

            return $data;
        } catch (ConnectionException $exception) {
            throw new SmsException('Could not connect to Faraz SMS: ' . $exception->getMessage(), 0, $exception);
        } catch (\Illuminate\Http\Client\RequestException $exception) {
            throw new SmsException('Faraz SMS API request failed: ' . $exception->getMessage(), (int) $exception->response->status(), $exception);
        }
    }

    private function lineNumber($params)
    {
        $line = isset($params['line_number']) ? $params['line_number'] : config('sms.drivers.Farazsms.line_number');
        if (!is_string($line) && !is_numeric($line)) {
            throw new \InvalidArgumentException('Faraz SMS line_number is required.');
        }

        $line = trim((string) $line);
        if ($line === '') {
            throw new \InvalidArgumentException('Faraz SMS line_number is required.');
        }

        return $line;
    }

    private function numberFormat($params)
    {
        $format = isset($params['number_format']) ? $params['number_format'] : config('sms.drivers.Farazsms.number_format', 'english');
        if ($format !== 'english' && $format !== 'persian') {
            throw new \InvalidArgumentException('Faraz SMS number_format must be english or persian.');
        }

        return $format;
    }

    private function recipients($mobile)
    {
        return is_array($mobile) ? array_values($mobile) : [$mobile];
    }

    public function sendMessages($mobile, $message, $params = [])
    {
        $payload = [
            'text' => $message,
            'recipients' => $this->recipients($mobile),
            'line_number' => $this->lineNumber($params),
            'number_format' => $this->numberFormat($params),
        ];
        if (isset($params['schedule'])) {
            $payload['schedule'] = $params['schedule'];
        }

        return $this->request('sms/simple', $payload);
    }

    public function sendMessageGroup($mobile = [], $message = [], $params = [])
    {
        if (count($mobile) !== count($message)) {
            throw new \InvalidArgumentException('Recipients and messages must have equal lengths.');
        }
        if (count(array_unique($message)) === 1) {
            return $this->sendMessages($mobile, reset($message), $params);
        }

        $peers = [];
        foreach ($mobile as $index => $recipient) {
            $peers[] = [
                'text' => $message[$index],
                'recipients' => [$recipient],
            ];
        }

        $payload = [
            'peers' => $peers,
            'line_number' => $this->lineNumber($params),
            'number_format' => $this->numberFormat($params),
        ];
        if (isset($params['schedule'])) {
            $payload['schedule'] = $params['schedule'];
        }

        return $this->request('sms/peer-to-peer', $payload);
    }

    public function sendVerifyCode($mobile, $template, $params = [])
    {
        if (!is_array($params)) {
            throw new \InvalidArgumentException('Faraz SMS verify parameters must be an array.');
        }

        $attributes = isset($params['attributes']) && is_array($params['attributes'])
            ? $params['attributes']
            : $params;
        unset($attributes['line_number'], $attributes['number_format'], $attributes['schedule'], $attributes['attributes']);

        $payload = [
            'code' => (string) $template,
            'recipient' => $mobile,
            'attributes' => $attributes ? $attributes : new \stdClass(),
            'line_number' => $this->lineNumber($params),
            'number_format' => $this->numberFormat($params),
        ];
        if (isset($params['schedule'])) {
            $payload['schedule'] = $params['schedule'];
        }

        return $this->request('sms/pattern', $payload);
    }
}
