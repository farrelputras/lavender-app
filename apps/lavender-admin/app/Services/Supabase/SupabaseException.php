<?php

namespace App\Services\Supabase;

use RuntimeException;

/**
 * A Supabase (GoTrue / PostgREST) call failed. The message is the server's `message`
 * field, so RPC authorization errors (`unauthorized`, cascade blocks) reach the UI.
 */
final class SupabaseException extends RuntimeException
{
    public function __construct(string $message, int $status = 0)
    {
        parent::__construct($message, $status);
    }
}
