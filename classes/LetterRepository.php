<?php

/**
 * @file classes/LetterRepository.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class LetterRepository
 *
 * @brief Database access for issued letters.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use Illuminate\Support\Facades\DB;

class LetterRepository
{
    public const TABLE = 'acceptance_letters';

    public function getBySubmission(int $contextId, int $submissionId): ?object
    {
        return DB::table(self::TABLE)
            ->where('context_id', $contextId)
            ->where('submission_id', $submissionId)
            ->first();
    }

    public function get(int $contextId, int $letterId): ?object
    {
        return DB::table(self::TABLE)
            ->where('context_id', $contextId)
            ->where('letter_id', $letterId)
            ->first();
    }

    public function getByToken(string $token): ?object
    {
        return DB::table(self::TABLE)->where('download_token', $token)->first();
    }

    public function getByCode(string $code): ?object
    {
        return DB::table(self::TABLE)->where('verification_code', strtoupper($code))->first();
    }

    /**
     * @return object[]
     */
    public function getMany(int $contextId, int $offset = 0, int $limit = 25, ?string $search = null): array
    {
        $q = DB::table(self::TABLE)->where('context_id', $contextId);
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $q->where(function ($w) use ($like, $search) {
                $w->where('letter_number', 'like', $like)
                    ->orWhere('recipient_name', 'like', $like)
                    ->orWhere('recipient_email', 'like', $like);
                if (ctype_digit(trim($search))) {
                    $w->orWhere('submission_id', (int) trim($search));
                }
            });
        }

        return $q->orderByDesc('letter_id')->offset($offset)->limit($limit)->get()->all();
    }

    public function count(int $contextId, ?string $search = null): int
    {
        $q = DB::table(self::TABLE)->where('context_id', $contextId);
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $q->where(function ($w) use ($like, $search) {
                $w->where('letter_number', 'like', $like)
                    ->orWhere('recipient_name', 'like', $like)
                    ->orWhere('recipient_email', 'like', $like);
                if (ctype_digit(trim($search))) {
                    $w->orWhere('submission_id', (int) trim($search));
                }
            });
        }

        return (int) $q->count();
    }

    public function insert(array $row): int
    {
        return (int) DB::table(self::TABLE)->insertGetId($row, 'letter_id');
    }

    public function update(int $letterId, array $fields): void
    {
        DB::table(self::TABLE)->where('letter_id', $letterId)->update($fields);
    }

    public function incrementDownloads(int $letterId): void
    {
        DB::table(self::TABLE)->where('letter_id', $letterId)->increment('download_count');
    }

    public function delete(int $letterId): void
    {
        DB::table(self::TABLE)->where('letter_id', $letterId)->delete();
    }

    /**
     * Random, unambiguous (no 0/O/1/I) uppercase code, unique across the table.
     */
    public function newVerificationCode(int $length = 12): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::table(self::TABLE)->where('verification_code', $code)->exists());

        return $code;
    }

    public function newDownloadToken(): string
    {
        return bin2hex(random_bytes(24));
    }
}
