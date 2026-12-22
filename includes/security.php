<?php
// ============================================
//  FUNGSI KESELAMATAN (dimuatkan oleh config.php)
// ============================================

/**
 * Cari medan terenkripsi yang sudah digunakan oleh akaun lain.
 * Enkripsi guna IV rawak, jadi perbandingan mesti dibuat selepas decrypt.
 *
 * @param array $values    ['email' => ..., 'phone' => ..., 'ic' => ..., 'bank_account' => ...]
 * @param int   $excludeId ID pengguna yang dikecualikan (semasa kemaskini)
 * @return string[] Nama medan yang pendua
 */
function findDuplicateFields($pdo, array $values, $excludeId = 0) {
    $normalize = function ($field, $value) {
        $value = (string) $value;
        return $field === 'email'
            ? strtolower(trim($value))
            : preg_replace('/[^0-9A-Za-z]/', '', $value);
    };

    $wanted = [];
    foreach (['email', 'phone', 'ic', 'bank_account'] as $field) {
        if (isset($values[$field]) && $normalize($field, $values[$field]) !== '') {
            $wanted[$field] = $normalize($field, $values[$field]);
        }
    }
    if (!$wanted) return [];

    $stmt = $pdo->prepare("SELECT email, phone, ic, bank_account FROM users WHERE id != ?");
    $stmt->execute([(int) $excludeId]);

    $found = [];
    while ($wanted && ($row = $stmt->fetch())) {
        foreach ($wanted as $field => $value) {
            if ($normalize($field, decryptData($row[$field])) === $value) {
                $found[] = $field;
                unset($wanted[$field]);
            }
        }
    }
    return $found;
}

/**
 * Jana token dan emel pautan untuk menetapkan kata laluan.
 *
 * @param array $user Mesti ada id, name, username
 */
function sendPasswordSetupLink($pdo, array $user, $email, $hours = 1) {
    $token = bin2hex(random_bytes(32));
    $expiry = date('Y-m-d H:i:s', time() + $hours * 3600);
    $pdo->prepare("UPDATE users SET reset_token = ?, reset_token_expiry = ? WHERE id = ?")
        ->execute([$token, $expiry, $user['id']]);

    $link = BASE_URL . 'reset_password.php?token=' . $token;
    $body = "<div style='font-family:Arial,sans-serif; max-width:600px; margin:auto;'>"
          . "<p>Salam sejahtera <strong>" . htmlspecialchars($user['name']) . "</strong>,</p>"
          . "<p>Nama pengguna anda: <strong>" . htmlspecialchars($user['username']) . "</strong></p>"
          . "<p>Klik pautan di bawah untuk menetapkan kata laluan. Pautan ini sah selama $hours jam.</p>"
          . "<p><a href='" . htmlspecialchars($link, ENT_QUOTES) . "'>Tetapkan Kata Laluan</a></p>"
          . "<p style='font-size:12px; color:#888;'>Abaikan emel ini jika anda tidak memerlukannya.</p>"
          . "</div>";

    return sendEmail($email, 'Tetapan Kata Laluan - MySISWA@JoC', $body);
}
