<?php
namespace WorkforceOne\Platform;

if (!defined('ABSPATH')) exit;

/** Thrown inside WholeSave::run() and caught there: the transaction is gone, so nothing more may be written (3.31.227). */
final class SaveBroken extends \RuntimeException
{
    /** @var bool the connection was lost while a statement was being sent; false: found before the next one was */
    public $sending;
    /** @var bool the connection was lost; false: the server took the transaction back (a deadlock, a lock waited for too long) */
    public $connection;

    public function __construct(bool $connection, bool $sending)
    {
        parent::__construct($connection ? 'The database connection was lost' : 'The database took the transaction back');
        $this->connection = $connection;
        $this->sending = $sending;
    }
}
