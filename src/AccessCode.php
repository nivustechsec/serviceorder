<?php

/**
 * -------------------------------------------------------------------------
 * Service Order plugin for GLPI
 * -------------------------------------------------------------------------
 * @license   GPL-3.0-or-later
 * @copyright Copyright (C) 2026 NivusTec
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Serviceorder;

use GLPIMailer;
use Log;
use Symfony\Component\Mime\Address;

/**
 * One-time code sent to the e-mail of the customer before the customer page shows the order.
 * The link alone (forwarded, leaked, seen over the shoulder) no longer exposes the data of the order.
 *
 * - 6 digits, valid for 10 minutes, only the last code sent works; stored as an HMAC, never in clear.
 * - 5 wrong attempts invalidate the code; at most 5 codes per hour and one per minute for each order.
 * - After the right code, the browser session can see that order for 12 hours.
 */
class AccessCode
{
    public const VALID_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const MAX_PER_HOUR = 5;
    public const RESEND_SECONDS = 60;
    public const SESSION_HOURS = 12;

    private const SESSION_KEY = 'plugin_serviceorder_access';

    public static function getTable(): string
    {
        return 'glpi_plugin_serviceorder_accesscodes';
    }

    public static function isRequired(): bool
    {
        return Settings::value('public_requires_code') === '1';
    }

    /** E-mail that receives the code: the one of the order (copied from the customer user when chosen). */
    public static function emailFor(ServiceOrder $order): string
    {
        $email = trim((string) ($order->fields['customer_email'] ?? ''));
        return GLPIMailer::validateAddress($email) ? $email : '';
    }

    /** "maria@example.com" -> "ma***@ex***.com" */
    public static function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $dot = strrpos($domain, '.');
        $host = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld = $dot === false ? '' : substr($domain, $dot);
        $part = static fn(string $s): string => mb_substr($s, 0, min(2, max(1, mb_strlen($s) - 1))) . '***';
        return $part($user) . '@' . $part($host) . $tld;
    }

    // ------------------------------------------------------------------
    // Session of the customer
    // ------------------------------------------------------------------

    public static function isVerified(ServiceOrder $order): bool
    {
        if (!self::isRequired()) {
            return true;
        }
        $until = (int) ($_SESSION[self::SESSION_KEY][(string) $order->fields['public_token']] ?? 0);
        return $until > time();
    }

    private static function markVerified(ServiceOrder $order): void
    {
        $_SESSION[self::SESSION_KEY][(string) $order->fields['public_token']] = time() + self::SESSION_HOURS * 3600;
    }

    // ------------------------------------------------------------------
    // Sending
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null last code of the order */
    private static function last(int $orders_id): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $row = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['plugin_serviceorder_serviceorders_id' => $orders_id],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ])->current();
        return $row ?: null;
    }

    /** Seconds until a new code can be sent (0 = now). */
    public static function waitSeconds(ServiceOrder $order): int
    {
        /** @var \DBmysql $DB */
        global $DB;
        $last = self::last($order->getID());
        $wait = 0;
        if ($last !== null) {
            $wait = max(0, strtotime((string) $last['date_creation']) + self::RESEND_SECONDS - time());
        }
        $hour = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => self::getTable(),
            'WHERE' => [
                'plugin_serviceorder_serviceorders_id' => $order->getID(),
                'date_creation' => ['>', date('Y-m-d H:i:s', time() - 3600)],
            ],
        ])->current();
        if ((int) $hour['cpt'] >= self::MAX_PER_HOUR) {
            $first = $DB->request([
                'SELECT' => 'date_creation',
                'FROM'   => self::getTable(),
                'WHERE'  => [
                    'plugin_serviceorder_serviceorders_id' => $order->getID(),
                    'date_creation' => ['>', date('Y-m-d H:i:s', time() - 3600)],
                ],
                'ORDER'  => 'id ASC',
                'LIMIT'  => 1,
            ])->current();
            $wait = max($wait, strtotime((string) $first['date_creation']) + 3600 - time());
        }
        return $wait;
    }

    /** True when there is a code that can still be typed. */
    public static function hasActiveCode(ServiceOrder $order): bool
    {
        $last = self::last($order->getID());
        return $last !== null
            && $last['date_used'] === null
            && (int) $last['attempts'] < self::MAX_ATTEMPTS
            && strtotime((string) $last['date_expiration']) > time();
    }

    private static function hash(ServiceOrder $order, string $code): string
    {
        return hash_hmac('sha256', $code, (string) $order->fields['public_token']);
    }

    /** Creates and e-mails a new code. Returns null when sent, or the message to show. */
    public static function send(ServiceOrder $order, string $ip): ?string
    {
        /** @var \DBmysql $DB */
        global $DB;

        $email = self::emailFor($order);
        if ($email === '') {
            return __('This order has no e-mail address registered.', 'serviceorder');
        }
        if (self::waitSeconds($order) > 0) {
            return __('A code was sent a moment ago. Wait a little before asking for another one.', 'serviceorder');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = time();
        // Only the newest code works.
        $DB->update(
            self::getTable(),
            ['date_expiration' => date('Y-m-d H:i:s', $now)],
            ['plugin_serviceorder_serviceorders_id' => $order->getID(), 'date_used' => null, 'date_expiration' => ['>', date('Y-m-d H:i:s', $now)]],
        );
        $DB->insert(self::getTable(), [
            'plugin_serviceorder_serviceorders_id' => $order->getID(),
            'code_hash'       => self::hash($order, $code),
            'email'           => $email,
            'attempts'        => 0,
            'ip'              => mb_substr($ip, 0, 45),
            'date_expiration' => date('Y-m-d H:i:s', $now + self::VALID_MINUTES * 60),
            'date_creation'   => date('Y-m-d H:i:s', $now),
        ]);

        // The e-mail leaves after the answer reaches the browser (PHP-FPM closes the request first):
        // a slow mail server does not hold the page. The result goes to the history of the order.
        $orders_id = $order->getID();
        register_shutdown_function(static function () use ($orders_id, $email, $code, $ip): void {
            $order = new ServiceOrder();
            if (!$order->getFromDB($orders_id)) {
                return;
            }
            $sent = self::mail($order, $email, $code);
            Log::history($orders_id, ServiceOrder::class, [0, '', sprintf(
                $sent
                    ? __('Access code sent to %1$s (customer page, IP %2$s)', 'serviceorder')
                    : __('The access code could not be sent to %1$s (customer page, IP %2$s): check the e-mail settings of GLPI', 'serviceorder'),
                self::mask($email),
                $ip,
            )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        });
        return null;
    }

    private static function mail(ServiceOrder $order, string $email, string $code): bool
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        $company = Settings::company((int) $order->fields['entities_id']);
        $from = (string) ($CFG_GLPI['from_email'] ?: $CFG_GLPI['admin_email']);
        if (!GLPIMailer::validateAddress($from)) {
            return false;
        }
        $subject = sprintf(__('Access code for the service order %s', 'serviceorder'), $order->getNumber());
        $intro = sprintf(
            __('Use the code below to see the service order %1$s of %2$s.', 'serviceorder'),
            $order->getNumber(),
            $company['name'],
        );
        $valid = sprintf(__('The code is valid for %d minutes.', 'serviceorder'), self::VALID_MINUTES);
        $ignore = __('If you did not ask for it, ignore this message: nobody can see the order without the code.', 'serviceorder');

        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:480px;margin:0 auto;color:#1d2939">'
            . '<div style="background:' . $esc($company['color']) . ';color:#fff;padding:16px 20px;border-radius:12px 12px 0 0;font-weight:bold;font-size:16px">' . $esc($company['name']) . '</div>'
            . '<div style="border:1px solid #e4e7ec;border-top:0;border-radius:0 0 12px 12px;padding:20px">'
            . '<p style="margin:0 0 16px">' . $esc($intro) . '</p>'
            . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:8px 0 16px;font-family:monospace">' . $esc($code) . '</p>'
            . '<p style="margin:0 0 8px;color:#475467">' . $esc($valid) . '</p>'
            . '<p style="margin:0;color:#667085;font-size:13px">' . $esc($ignore) . '</p>'
            . '</div></div>';
        $text = $intro . "\n\n" . $code . "\n\n" . $valid . "\n" . $ignore . "\n";

        $mailer = new GLPIMailer();
        $mail = $mailer->getEmail();
        $mail->from(new Address($from, (string) ($company['name'] ?: ($CFG_GLPI['from_email_name'] ?? ''))));
        $mail->to(new Address($email, (string) ($order->fields['customer_name'] ?? '')));
        $mail->subject($subject);
        $mail->text($text);
        $mail->html($html);
        return (bool) $mailer->send();
    }

    // ------------------------------------------------------------------
    // Checking
    // ------------------------------------------------------------------

    /** Checks the typed code. Returns null when right (session unlocked), or the message to show. */
    public static function verify(ServiceOrder $order, string $typed, string $ip): ?string
    {
        /** @var \DBmysql $DB */
        global $DB;

        $typed = preg_replace('/\D/', '', $typed) ?? '';
        $last = self::last($order->getID());
        if (
            $last === null
            || $last['date_used'] !== null
            || strtotime((string) $last['date_expiration']) <= time()
            || (int) $last['attempts'] >= self::MAX_ATTEMPTS
        ) {
            return __('The code expired. Ask for a new one.', 'serviceorder');
        }
        // The attempt is counted before the comparison, in one statement: parallel requests cannot try more
        // codes than the limit.
        $DB->update(
            self::getTable(),
            ['attempts' => new \Glpi\DBAL\QueryExpression($DB->quoteName('attempts') . ' + 1')],
            ['id' => $last['id'], 'attempts' => ['<', self::MAX_ATTEMPTS]],
        );
        if (Compat::affectedRows() < 1) {
            return __('Too many wrong attempts. Ask for a new code.', 'serviceorder');
        }
        $attempts = (int) $last['attempts'] + 1;
        if (strlen($typed) !== 6 || !hash_equals((string) $last['code_hash'], self::hash($order, $typed))) {
            return $attempts >= self::MAX_ATTEMPTS
                ? __('Too many wrong attempts. Ask for a new code.', 'serviceorder')
                : __('Wrong code. Check the e-mail and try again.', 'serviceorder');
        }
        $DB->update(self::getTable(), ['date_used' => date('Y-m-d H:i:s')], ['id' => $last['id']]);
        self::markVerified($order);
        Log::history($order->getID(), ServiceOrder::class, [0, '', sprintf(
            __('Customer page opened with the access code (IP %s)', 'serviceorder'),
            $ip,
        )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return null;
    }
}
