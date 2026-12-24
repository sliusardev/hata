<?php

namespace Hata\Outbox;

/**
 * Who a message is for: the team, through the channels ticked for it, or the customer, by email.
 */
enum Audience: string
{
    case Team = 'team';
    case Customer = 'customer';
}
