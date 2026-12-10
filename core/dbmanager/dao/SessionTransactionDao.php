<?php

// Transaction control for code that owns a legacy-session transaction (installers, rollbacks, workers). Each call runs the
// same execQuery() statement the callers ran, so the result (false on failure, already logged) is unchanged.

declare(strict_types=1);

namespace Synth\Core\DbManager\Dao;

/** BEGIN, COMMIT and ROLLBACK on one legacy session. */
final class SessionTransactionDao
{
    public function __construct(private readonly object $db) {}

    /** Opens a transaction; false when the statement failed. */
    public function begin(): mixed
    {
        return $this->db->execQuery('BEGIN');
    }

    /** Commits the open transaction; false when the statement failed. */
    public function commit(): mixed
    {
        return $this->db->execQuery('COMMIT');
    }

    /** Rolls the open transaction back; false when the statement failed. */
    public function rollback(): mixed
    {
        return $this->db->execQuery('ROLLBACK');
    }
}
