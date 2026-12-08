<?php

namespace App\Exception;

class OrderTotalTooLargeException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Order total exceeds the maximum supported amount.');
    }
}
