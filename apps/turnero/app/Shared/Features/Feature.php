<?php

namespace App\Shared\Features;

/**
 * Capacidades que una sede puede activar o desactivar (config/turnero.php, ADR-06).
 */
enum Feature: string
{
    case Transfer = 'transfer';
    case Recall = 'recall';
    case GeneralQueue = 'general_queue';
    case GmailInbox = 'gmail_inbox';
}
