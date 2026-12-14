<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use Medoo\Medoo;

final class NotificationController
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context
    ) {
    }

    public function index(Request $request): Response
    {
        $userId = (int) $this->context->userId();
        $rows = $this->db->select('notifications', '*', [
            'user_id' => $userId,
            'ORDER' => ['id' => 'DESC'],
            'LIMIT' => 50,
        ]) ?: [];
        $unread = (int) $this->db->count('notifications', ['user_id' => $userId, 'read_at' => null]);
        return Response::ok($rows, ['unread_count' => $unread]);
    }

    public function markRead(Request $request): Response
    {
        $id = (int) $request->param('id');
        $this->db->update('notifications', ['read_at' => date('Y-m-d H:i:s')], [
            'id' => $id,
            'user_id' => (int) $this->context->userId(),
        ]);
        return Response::ok(['read' => true]);
    }

    public function subscribePush(Request $request): Response
    {
        $input = $request->json();
        $endpoint = trim((string) ($input['endpoint'] ?? ''));
        $p256dh = trim((string) ($input['keys']['p256dh'] ?? $input['p256dh'] ?? ''));
        $auth = trim((string) ($input['keys']['auth'] ?? $input['auth'] ?? ''));

        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            return Response::error('VALIDATION_ERROR', 'Gecerli bir Web Push abonelik nesnesi gereklidir.', 422);
        }

        $userId = (int) $this->context->userId();
        $existing = $this->db->get('push_subscriptions', 'id', ['user_id' => $userId, 'endpoint' => $endpoint]);
        if ($existing) {
            $this->db->update('push_subscriptions', ['p256dh' => $p256dh, 'auth' => $auth], ['id' => (int) $existing]);
            return Response::ok(['subscribed' => true, 'id' => (int) $existing]);
        }

        $this->db->insert('push_subscriptions', [
            'school_id' => $this->context->schoolId(),
            'user_id' => $userId,
            'endpoint' => mb_substr($endpoint, 0, 500),
            'p256dh' => mb_substr($p256dh, 0, 255),
            'auth' => mb_substr($auth, 0, 255),
        ]);
        return Response::created(['subscribed' => true, 'id' => (int) $this->db->id()]);
    }

    public function unsubscribePush(Request $request): Response
    {
        $input = $request->json();
        $endpoint = trim((string) ($input['endpoint'] ?? ''));
        $where = ['user_id' => (int) $this->context->userId()];
        if ($endpoint !== '') {
            $where['endpoint'] = $endpoint;
        }
        $this->db->delete('push_subscriptions', $where);
        return Response::ok(['unsubscribed' => true]);
    }
}
