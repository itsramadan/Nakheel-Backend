<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FirebaseNotification;

/**
 * قناة إرسال push notification فعلي عن طريق Firebase Cloud Messaging.
 * بتشتغل جنب قناة 'database' العادية (مش بديلة عنها) - كل إشعار بيتسجل
 * في جدول notifications زي ما هو، وكمان بيتبعت push لو:
 * - الموديل (User/Client) عنده fcm_token محفوظ.
 * - الإشعار نفسه عامل method اسمها toFcm().
 * - Firebase متظبط (service account key موجود - شوف AppServiceProvider).
 * - مكتبة kreait/firebase-php متضايفة فعلاً لـ composer.
 *
 * لو أي شرط من دول مش متحقق، بنرجع من غير ما نعمل حاجة (مفيش error)
 * عشان الإشعار يفضل يتسجل في الداتابيز حتى لو الـ push فشل.
 *
 * ملاحظات مهمة (اتعلمناها من مشكلة حقيقية على السيرفر):
 * - Messaging هنا interface مش class، فلازم interface_exists() مش class_exists()
 *   (class_exists بترجع false للـ interfaces، وده كان مخلي الـ push مايتبعتش خالص).
 * - kreait/firebase-php 8.x شالت CloudMessage::withTarget()، والطريقة الصح
 *   CloudMessage::new()->toToken($token).
 * - السيرفر شغال بـ LOG_LEVEL=error، فالفشل بيتسجل كـ error عشان يبان في اللوج.
 */
class FcmChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        $token = $notifiable->fcm_token ?? null;

        if (! $token) {
            return;
        }

        if (! interface_exists(Messaging::class) || ! app()->bound(Messaging::class)) {
            return;
        }

        try {
            $payload = $notification->toFcm($notifiable);

            $data = array_map('strval', $payload['data'] ?? []);

            $message = CloudMessage::new()
                ->toToken($token)
                ->withNotification(FirebaseNotification::create($payload['title'], $payload['body']))
                ->withData($data)
                ->withDefaultSounds();

            app(Messaging::class)->send($message);
        } catch (\Throwable $e) {
            Log::error('FCM push failed: '.$e->getMessage(), [
                'notifiable_type' => $notifiable::class,
                'notifiable_id' => $notifiable->id ?? null,
                'notification' => $notification::class,
            ]);
        }
    }
}
