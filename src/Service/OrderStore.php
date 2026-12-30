<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Orders in SQLite. Amounts are whole cents; the status mirrors the Mollie payment. */
final class OrderStore
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/orders.sqlite')] private string $database) {}

    private function db(): \PDO
    {
        $db = new \PDO('sqlite:'.$this->database, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('CREATE TABLE IF NOT EXISTS orders (number TEXT PRIMARY KEY, token TEXT UNIQUE NOT NULL, created_at TEXT NOT NULL, locale TEXT NOT NULL, email TEXT NOT NULL, customer TEXT NOT NULL, lines TEXT NOT NULL, total_cents INTEGER NOT NULL, status TEXT NOT NULL, payment_id TEXT, paid_at TEXT)');
        return $db;
    }

    /** @param array{name: string, email: string, street: string, postcode: string, city: string, country: string, phone: string} $customer */
    public function create(string $locale, array $customer, array $lines, int $totalCents): array
    {
        $order = ['number' => 'LN-'.strtoupper(bin2hex(random_bytes(4))), 'token' => bin2hex(random_bytes(16)), 'created_at' => gmdate('c'), 'locale' => $locale, 'email' => $customer['email'], 'customer' => json_encode($customer, JSON_THROW_ON_ERROR), 'lines' => json_encode($lines, JSON_THROW_ON_ERROR), 'total_cents' => $totalCents, 'status' => 'open', 'payment_id' => null, 'paid_at' => null];
        $this->db()->prepare('INSERT INTO orders VALUES (:number, :token, :created_at, :locale, :email, :customer, :lines, :total_cents, :status, :payment_id, :paid_at)')->execute($order);
        return $this->decode($order);
    }

    public function byToken(string $token): ?array { return $this->one('token', $token); }

    public function byNumber(string $number): ?array { return $this->one('number', $number); }

    public function attachPayment(string $number, string $paymentId): void
    {
        $this->db()->prepare("UPDATE orders SET payment_id = ?, status = 'open' WHERE number = ? AND status != 'paid'")->execute([$paymentId, $number]);
    }

    /**
     * True only for the one call that moves the order to paid, so confirmation mails go out exactly once. A paid order never moves back.
     * Any payment of the order may pay it, also an older link; other statuses only count for the current payment.
     */
    public function setStatus(string $number, string $paymentId, string $status): bool
    {
        $query = $this->db()->prepare('UPDATE orders SET status = :status, payment_id = :payment, paid_at = CASE WHEN :status = \'paid\' THEN :now ELSE paid_at END WHERE number = :number AND (payment_id = :payment OR :status = \'paid\') AND status != \'paid\' AND status != :status');
        $query->execute(['status' => $status, 'payment' => $paymentId, 'now' => gmdate('c'), 'number' => $number]);
        return $status === 'paid' && $query->rowCount() === 1;
    }

    /** Newest first, for /admin. */
    public function all(int $limit = 200): array
    {
        if (!is_file($this->database)) { return []; }
        $query = $this->db()->prepare('SELECT * FROM orders ORDER BY created_at DESC LIMIT ?');
        $query->bindValue(1, $limit, \PDO::PARAM_INT);
        $query->execute();
        return array_map($this->decode(...), $query->fetchAll(\PDO::FETCH_ASSOC));
    }

    private function one(string $column, string $value): ?array
    {
        $query = $this->db()->prepare("SELECT * FROM orders WHERE $column = ?");
        $query->execute([$value]);
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        return $row ? $this->decode($row) : null;
    }

    private function decode(array $row): array
    {
        return ['customer' => json_decode($row['customer'], true), 'lines' => json_decode($row['lines'], true)] + $row;
    }
}
