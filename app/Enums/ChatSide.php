<?php

namespace App\Enums;

/**
 * The two sides of a chat thread: the child's guardian and the teacher.
 */
enum ChatSide: string
{
    case Guardian = 'guardian';
    case Staff = 'staff';

    public function other(): self
    {
        return $this === self::Guardian ? self::Staff : self::Guardian;
    }

    /**
     * The thread column holding this side's read mark.
     */
    public function readColumn(): string
    {
        return $this->value.'_read_id';
    }
}
