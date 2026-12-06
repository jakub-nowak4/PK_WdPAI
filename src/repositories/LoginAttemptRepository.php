<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\LoginAttemptStats;

// Nieudane próby logowania (tabela login_attempts, docs/api.md 2.4). Cały SQL limitu prób jest tutaj;
// progi i okno ustala AuthService. Czas liczy baza (now()), nie PHP.
final class LoginAttemptRepository extends BaseRepository
{
    // Jedno zapytanie: liczniki pary i IP w oknie oraz sekundy do wygaśnięcia najstarszej próby (minimum 1).
    // Para jest podzbiorem wierszy tego samego IP, więc wystarczy jeden skan indeksu login_attempts_ip_idx.
    public function statsFor(string $emailHash, string $ip, int $windowMinutes): LoginAttemptStats
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FILTER (WHERE email_hash = :email_hash)::INTEGER AS pair_count,
                    COUNT(*)::INTEGER AS ip_count,
                    CEIL(EXTRACT(EPOCH FROM (
                        MIN(created_at) FILTER (WHERE email_hash = :email_hash_oldest)
                        + make_interval(mins => :window_pair) - now()
                    )))::INTEGER AS pair_seconds,
                    CEIL(EXTRACT(EPOCH FROM (
                        MIN(created_at) + make_interval(mins => :window_ip) - now()
                    )))::INTEGER AS ip_seconds
             FROM login_attempts
             WHERE ip = :ip
               AND created_at > now() - make_interval(mins => :window)'
        );
        $statement->execute([
            'email_hash' => $emailHash,
            'email_hash_oldest' => $emailHash,
            'window_pair' => $windowMinutes,
            'window_ip' => $windowMinutes,
            'ip' => $ip,
            'window' => $windowMinutes,
        ]);
        $row = $statement->fetch();

        return new LoginAttemptStats(
            (int) $row['pair_count'],
            (int) $row['ip_count'],
            $row['pair_seconds'] === null ? null : max(1, (int) $row['pair_seconds']),
            $row['ip_seconds'] === null ? null : max(1, (int) $row['ip_seconds']),
        );
    }

    // Zapis jednej nieudanej próby i sprzątanie wpisów starszych niż 24 h (indeks login_attempts_created_idx).
    public function recordFailure(string $emailHash, string $ip): void
    {
        $insert = $this->pdo->prepare('INSERT INTO login_attempts (email_hash, ip) VALUES (:email_hash, :ip)');
        $insert->execute(['email_hash' => $emailHash, 'ip' => $ip]);

        $this->pdo->exec("DELETE FROM login_attempts WHERE created_at < now() - INTERVAL '1 day'");
    }

    // Udane logowanie zeruje licznik swojej pary (e-mail + IP).
    public function clearPair(string $emailHash, string $ip): void
    {
        $statement = $this->pdo->prepare('DELETE FROM login_attempts WHERE email_hash = :email_hash AND ip = :ip');
        $statement->execute(['email_hash' => $emailHash, 'ip' => $ip]);
    }
}
