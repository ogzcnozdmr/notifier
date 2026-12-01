<?php

namespace Ogzcnozdmr\Notifier;

enum Outcome
{
    case Delivered;
    case Retry;
    case Rejected;
}
