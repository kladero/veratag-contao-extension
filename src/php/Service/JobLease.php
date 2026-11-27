<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use VeraTag\Contao\Exception\InvalidPayload;

/** An atomic database lease serializes work across frontend, CLI and admin workers. */
final readonly class JobLease
{
    private const LEASE_SECONDS = 600;

    public function __construct(private Connection $db)
    {
    }

    public function acquire(string $job): ?string
    {
        if (!in_array($job, ['pull', 'renderer'], true)) {
            throw new InvalidPayload('Unknown scheduled vera[tag] operation.');
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $start = $now->format('Y-m-d H:i:s');
        $end = $now->modify('+' . self::LEASE_SECONDS . ' seconds')->format('Y-m-d H:i:s');
        $holder = bin2hex(random_bytes(16));
        try {
            $this->db->insert('tl_veratag_job_lease', [
                'job_name' => $job,
                'holder_id' => $holder,
                'lease_expires_at' => $end,
                'last_started_at' => $start,
                'last_finished_at' => null,
            ]);
            return $holder;
        } catch (UniqueConstraintViolationException) {
            // A competing worker won the initial insert: use a single conditional
            // update, never a SELECT followed by a separate non-atomic claim.
            $claimed = $this->db->executeStatement(
                'UPDATE tl_veratag_job_lease SET holder_id = ?, lease_expires_at = ?, last_started_at = ? '
                . 'WHERE job_name = ? AND lease_expires_at <= ?',
                [$holder, $end, $start, $job, $start]
            );
            if ($claimed > 1) {
                throw new InvalidPayload('An unexpected number of scheduler leases were claimed.');
            }
            return $claimed === 1 ? $holder : null;
        }
    }

    public function release(string $job, string $holder): void
    {
        $finished = gmdate('Y-m-d H:i:s');
        $updated = $this->db->executeStatement(
            'UPDATE tl_veratag_job_lease SET holder_id = ?, lease_expires_at = ?, last_finished_at = ? '
            . 'WHERE job_name = ? AND holder_id = ?',
            ['', $finished, $finished, $job, $holder]
        );
        if ($updated !== 1) {
            throw new InvalidPayload('Scheduled operation lost its database lease.');
        }
    }
}
