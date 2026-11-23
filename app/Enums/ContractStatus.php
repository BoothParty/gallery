<?php

namespace App\Enums;

/**
 * Where a contract stands in Documenso. A draft holds the uploaded PDF while
 * its fields are reviewed; once sent, only the client is left to sign it.
 */
enum ContractStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Signed = 'signed';
    case Rejected = 'rejected';
}
