<?php

namespace App\Enums;

/**
 * The fixed set of occasions clients browse frames by. A frame can sit in
 * several of them.
 */
enum FrameCategory: string
{
    case Wedding = 'wedding';
    case Birthday = 'birthday';
    case Baptism = 'baptism';
    case Corporate = 'corporate';
    case Party = 'party';
    case Holidays = 'holidays';
}
