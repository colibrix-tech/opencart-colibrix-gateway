<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/util.php';

class ColibrixGatewayRepository
{
    const TABLE_PAYMENT = 'colibrix_gateway_payment';
    const TABLE_TOKEN = 'colibrix_gateway_token';
    const TABLE_WEBHOOK = 'colibrix_gateway_webhook';

    private $db;

    public function __construct($registry)
    {
        $this->db = $registry->get('db');
    }

    public function install()
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . self::TABLE_PAYMENT . "` (
            `payment_id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `order_id` INT(11) UNSIGNED NOT NULL,
            `payment_method` VARCHAR(32) NOT NULL DEFAULT '',
            `tracking_id` VARCHAR(191) DEFAULT NULL,
            `payment_uid` VARCHAR(191) DEFAULT NULL,
            `status` VARCHAR(64) DEFAULT NULL,
            `redirect_url_host` VARCHAR(191) DEFAULT NULL,
            `payload_json` MEDIUMTEXT NULL,
            `response_json` MEDIUMTEXT NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`payment_id`),
            UNIQUE KEY `uniq_order_id` (`order_id`),
            KEY `idx_tracking_id` (`tracking_id`),
            KEY `idx_payment_uid` (`payment_uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . self::TABLE_TOKEN . "` (
            `token_id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `purpose` VARCHAR(32) NOT NULL,
            `token_hash` CHAR(64) NOT NULL,
            `order_id` INT(11) UNSIGNED NOT NULL DEFAULT 0,
            `expires_at` DATETIME NOT NULL,
            `consumed_at` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`token_id`),
            UNIQUE KEY `uniq_token_hash` (`token_hash`),
            KEY `idx_purpose_expires_at` (`purpose`, `expires_at`),
            KEY `idx_order_id` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . self::TABLE_WEBHOOK . "` (
            `webhook_id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `event_hash` CHAR(64) NOT NULL,
            `order_id` INT(11) UNSIGNED NOT NULL DEFAULT 0,
            `tracking_id` VARCHAR(191) DEFAULT NULL,
            `payment_uid` VARCHAR(191) DEFAULT NULL,
            `status` VARCHAR(64) DEFAULT NULL,
            `payload_json` MEDIUMTEXT NULL,
            `processed_at` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`webhook_id`),
            UNIQUE KEY `uniq_event_hash` (`event_hash`),
            KEY `idx_order_id` (`order_id`),
            KEY `idx_tracking_id` (`tracking_id`),
            KEY `idx_payment_uid` (`payment_uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    }

    public function uninstall()
    {
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . self::TABLE_WEBHOOK . "`");
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . self::TABLE_TOKEN . "`");
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . self::TABLE_PAYMENT . "`");
    }

    public function savePayment(array $data)
    {
        $record = $this->preparePaymentRecord($data);
        $existing = $this->findPaymentByOrderId($record['order_id']);

        if ($existing) {
            foreach (array('payment_method', 'tracking_id', 'payment_uid', 'status', 'redirect_url_host', 'payload_json', 'response_json') as $field) {
                if ($record[$field] === '' && isset($existing[$field])) {
                    $record[$field] = (string)$existing[$field];
                }
            }

            $this->db->query("UPDATE `" . DB_PREFIX . self::TABLE_PAYMENT . "` SET " . $this->buildPaymentSqlSet($record, false) . " WHERE `order_id` = '" . (int)$record['order_id'] . "'");
            return true;
        }

        $this->db->query("INSERT INTO `" . DB_PREFIX . self::TABLE_PAYMENT . "` SET " . $this->buildPaymentSqlSet($record, true));
        return true;
    }

    public function findPaymentByOrderId($orderId)
    {
        return $this->getPaymentRow("`order_id` = '" . (int)$orderId . "'");
    }

    public function findPaymentByUid($uid)
    {
        return $this->getPaymentRow("`payment_uid` = '" . $this->db->escape((string)$uid) . "'");
    }

    public function findPaymentByTrackingId($trackingId)
    {
        return $this->getPaymentRow("`tracking_id` = '" . $this->db->escape((string)$trackingId) . "'");
    }

    public function storeSingleUseToken($purpose, $token, $expires, $orderId)
    {
        $this->cleanupExpiredTokens();

        $this->db->query("INSERT INTO `" . DB_PREFIX . self::TABLE_TOKEN . "` SET
            `purpose` = '" . $this->db->escape((string)$purpose) . "',
            `token_hash` = '" . $this->db->escape(hash('sha256', (string)$token)) . "',
            `order_id` = '" . (int)$orderId . "',
            `expires_at` = '" . $this->db->escape(date('Y-m-d H:i:s', (int)$expires)) . "',
            `created_at` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'");

        return true;
    }

    public function consumeSingleUseToken($purpose, $token)
    {
        $this->db->query("UPDATE `" . DB_PREFIX . self::TABLE_TOKEN . "` SET
            `consumed_at` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'
            WHERE `purpose` = '" . $this->db->escape((string)$purpose) . "'
              AND `token_hash` = '" . $this->db->escape(hash('sha256', (string)$token)) . "'
              AND `consumed_at` IS NULL
              AND `expires_at` >= '" . $this->db->escape(date('Y-m-d H:i:s')) . "'");

        return method_exists($this->db, 'countAffected') ? ((int)$this->db->countAffected() === 1) : true;
    }

    public function storeWebhookEvent($eventHash, array $normalized, $orderId, array $payload)
    {
        $eventHash = (string)$eventHash;
        $query = $this->db->query("SELECT `webhook_id` FROM `" . DB_PREFIX . self::TABLE_WEBHOOK . "` WHERE `event_hash` = '" . $this->db->escape($eventHash) . "' LIMIT 1");
        if ($query->num_rows) {
            return false;
        }

        $this->db->query("INSERT INTO `" . DB_PREFIX . self::TABLE_WEBHOOK . "` SET
            `event_hash` = '" . $this->db->escape($eventHash) . "',
            `order_id` = '" . (int)$orderId . "',
            `tracking_id` = " . $this->sqlNullableString(isset($normalized['tracking_id']) ? $normalized['tracking_id'] : '', 191) . ",
            `payment_uid` = " . $this->sqlNullableString(isset($normalized['uid']) ? $normalized['uid'] : '', 191) . ",
            `status` = " . $this->sqlNullableString(isset($normalized['status']) ? $normalized['status'] : '', 64) . ",
            `payload_json` = " . $this->sqlNullableString(ColibrixGatewayUtil::encodeJson($payload), null) . ",
            `processed_at` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "',
            `created_at` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'");

        return true;
    }

    private function getPaymentRow($where)
    {
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . self::TABLE_PAYMENT . "` WHERE " . $where . " ORDER BY `payment_id` DESC LIMIT 1");

        return $query->num_rows ? $query->row : array();
    }

    private function preparePaymentRecord(array $data)
    {
        return array(
            'order_id' => (int)(isset($data['order_id']) ? $data['order_id'] : 0),
            'payment_method' => ColibrixGatewayUtil::limit(isset($data['payment_method']) ? $data['payment_method'] : '', 32),
            'tracking_id' => ColibrixGatewayUtil::limit(isset($data['tracking_id']) ? $data['tracking_id'] : '', 191),
            'payment_uid' => ColibrixGatewayUtil::limit(isset($data['payment_uid']) ? $data['payment_uid'] : '', 191),
            'status' => ColibrixGatewayUtil::limit(isset($data['status']) ? $data['status'] : '', 64),
            'redirect_url_host' => ColibrixGatewayUtil::limit(isset($data['redirect_url_host']) ? $data['redirect_url_host'] : '', 191),
            'payload_json' => isset($data['payload_json']) ? (string)$data['payload_json'] : '',
            'response_json' => isset($data['response_json']) ? (string)$data['response_json'] : '',
            'updated_at' => date('Y-m-d H:i:s')
        );
    }

    private function buildPaymentSqlSet(array $record, $includeCreated)
    {
        $set = array(
            "`order_id` = '" . (int)$record['order_id'] . "'",
            "`payment_method` = '" . $this->db->escape((string)$record['payment_method']) . "'",
            "`tracking_id` = " . $this->sqlNullableString($record['tracking_id'], 191),
            "`payment_uid` = " . $this->sqlNullableString($record['payment_uid'], 191),
            "`status` = " . $this->sqlNullableString($record['status'], 64),
            "`redirect_url_host` = " . $this->sqlNullableString($record['redirect_url_host'], 191),
            "`payload_json` = " . $this->sqlNullableString($record['payload_json'], null),
            "`response_json` = " . $this->sqlNullableString($record['response_json'], null),
            "`updated_at` = '" . $this->db->escape((string)$record['updated_at']) . "'"
        );

        if ($includeCreated) {
            $set[] = "`created_at` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'";
        }

        return implode(', ', $set);
    }

    private function sqlNullableString($value, $maxLength)
    {
        if ($value === null || $value === '') {
            return 'NULL';
        }

        if ($maxLength !== null) {
            $value = ColibrixGatewayUtil::limit($value, (int)$maxLength);
        }

        return "'" . $this->db->escape((string)$value) . "'";
    }

    private function cleanupExpiredTokens()
    {
        $this->db->query("DELETE FROM `" . DB_PREFIX . self::TABLE_TOKEN . "` WHERE `expires_at` < '" . $this->db->escape(date('Y-m-d H:i:s', time() - 86400)) . "'");
    }
}
