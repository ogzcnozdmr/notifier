<?php

namespace Ogzcnozdmr\Notifier;

enum Level: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';
}
