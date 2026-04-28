<?php
function notif_insert(PDO $pdo, array $n): bool {
    $sql = "INSERT IGNORE INTO notifications
            (hotel_id, user_id, actor_user_id, entity_type, entity_id, title, body, notif_type, event_key, created_at)
            VALUES
            (:hotel_id, :user_id, :actor_user_id, :entity_type, :entity_id, :title, :body, :notif_type, :event_key, NOW())";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute($n);
}

/**
 * إرسال إشعار لمجموعة مستخدمين
 */
function notif_broadcast(PDO $pdo, array $userIds, array $base): void {
    $userIds = array_values(array_unique(array_filter($userIds)));
    foreach ($userIds as $uid) {
        // ما نبعتش إشعار لنفس الشخص اللي عمل الحدث
        if (!empty($base['actor_user_id']) && (int)$uid === (int)$base['actor_user_id']) continue;

        notif_insert($pdo, $base + ['user_id' => (int)$uid]);
    }
}
