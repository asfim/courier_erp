<?php

namespace App\Modules\Integration\Services;

use App\Modules\Integration\Models\NotificationLog;
use App\Modules\Integration\Models\NotificationTemplate;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\System\Services\SettingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class NotificationDispatcher
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    /**
     * Dispatch multi-channel notifications (In-App DB, Email, SMS, WhatsApp) using configurable templates.
     */
    public function dispatchParcelNotification(Parcel $parcel, string $eventKey, ?string $extraStatus = null): void
    {
        if (! Schema::hasTable('notification_logs') || ! Schema::hasTable('notification_templates')) {
            return;
        }

        $placeholders = [
            '{tracking_number}' => $parcel->tracking_number,
            '{status}' => $extraStatus ?: $parcel->current_status,
            '{cod_amount}' => (string) $parcel->cod_amount,
            '{receiver_name}' => $parcel->receiver_name,
        ];

        $defaultSubject = "Parcel {$parcel->tracking_number}: {$placeholders['{status}']}";
        $defaultBody = "Update for parcel {$parcel->tracking_number}: Current status is {$placeholders['{status}']}.";

        $merchantUser = $parcel->merchant?->user;
        $customerUser = $parcel->customer?->user;

        // 1. In-App Database Notification for linked Merchant & Customer portal users
        foreach (array_filter([$merchantUser, $customerUser]) as $recipientUser) {
            $rendered = $this->renderTemplate($parcel->company_id, $eventKey, 'database', $placeholders, $defaultSubject, $defaultBody);
            if ($rendered === null) {
                continue;
            }

            NotificationLog::create([
                'company_id' => $parcel->company_id,
                'user_id' => $recipientUser->id,
                'parcel_id' => $parcel->id,
                'channel' => 'database',
                'recipient' => $recipientUser->email,
                'event_key' => $eventKey,
                'subject' => $rendered['subject'],
                'message' => $rendered['body'],
                'status' => 'sent',
                'sent_at' => now(),
            ]);
        }

        // 2. SMS Channel (receiver phone when SMS template active or SMS gateway configured)
        $smsTpl = NotificationTemplate::query()
            ->where('company_id', $parcel->company_id)
            ->where('event_key', $eventKey)
            ->where('channel', 'sms')
            ->where('is_active', true)
            ->first();

        if ($smsTpl && $parcel->receiver_phone) {
            $body = strtr($smsTpl->body_template, $placeholders);
            $gatewayUrl = (string) $this->settings->get('notifications', 'sms_gateway_url', '', $parcel->company_id);
            $respText = 'Logged locally (SMS gateway URL not configured)';
            $status = 'sent';

            if ($gatewayUrl !== '') {
                try {
                    $httpResp = Http::timeout(5)->post($gatewayUrl, [
                        'to' => $parcel->receiver_phone,
                        'message' => $body,
                    ]);
                    $status = $httpResp->successful() ? 'sent' : 'failed';
                    $respText = substr($httpResp->body(), 0, 500);
                } catch (\Throwable $e) {
                    $status = 'failed';
                    $respText = $e->getMessage();
                }
            }

            NotificationLog::create([
                'company_id' => $parcel->company_id,
                'user_id' => $customerUser?->id,
                'parcel_id' => $parcel->id,
                'channel' => 'sms',
                'recipient' => $parcel->receiver_phone,
                'event_key' => $eventKey,
                'subject' => $smsTpl->subject,
                'message' => $body,
                'provider_response' => $respText,
                'status' => $status,
                'sent_at' => now(),
            ]);
        }

        // 3. WhatsApp Channel (when WhatsApp template active)
        $waTpl = NotificationTemplate::query()
            ->where('company_id', $parcel->company_id)
            ->where('event_key', $eventKey)
            ->where('channel', 'whatsapp')
            ->where('is_active', true)
            ->first();

        if ($waTpl && $parcel->receiver_phone) {
            $body = strtr($waTpl->body_template, $placeholders);
            $waUrl = (string) $this->settings->get('notifications', 'whatsapp_gateway_url', '', $parcel->company_id);
            $respText = 'Logged locally (WhatsApp gateway URL not configured)';
            $status = 'sent';

            if ($waUrl !== '') {
                try {
                    $httpResp = Http::timeout(5)->post($waUrl, [
                        'to' => $parcel->receiver_phone,
                        'text' => $body,
                    ]);
                    $status = $httpResp->successful() ? 'sent' : 'failed';
                    $respText = substr($httpResp->body(), 0, 500);
                } catch (\Throwable $e) {
                    $status = 'failed';
                    $respText = $e->getMessage();
                }
            }

            NotificationLog::create([
                'company_id' => $parcel->company_id,
                'user_id' => $customerUser?->id,
                'parcel_id' => $parcel->id,
                'channel' => 'whatsapp',
                'recipient' => $parcel->receiver_phone,
                'event_key' => $eventKey,
                'subject' => $waTpl->subject,
                'message' => $body,
                'provider_response' => $respText,
                'status' => $status,
                'sent_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, string>  $placeholders
     * @return array{subject: string, body: string}|null
     */
    private function renderTemplate(
        int $companyId,
        string $eventKey,
        string $channel,
        array $placeholders,
        string $defaultSubject,
        string $defaultBody,
    ): ?array {
        $tpl = NotificationTemplate::query()
            ->where('company_id', $companyId)
            ->where('event_key', $eventKey)
            ->where('channel', $channel)
            ->first();

        if ($tpl && ! $tpl->is_active) {
            return null;
        }

        return [
            'subject' => strtr($tpl?->subject ?: $defaultSubject, $placeholders),
            'body' => strtr($tpl?->body_template ?: $defaultBody, $placeholders),
        ];
    }
}
