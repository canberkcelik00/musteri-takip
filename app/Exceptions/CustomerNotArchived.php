<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Only an archived customer can be deleted with its whole history (U-46).
 */
class CustomerNotArchived extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('customers.purge_needs_archive'));
    }
}
