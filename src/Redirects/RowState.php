<?php

namespace Hata\Redirects;

enum RowState: string
{
    case Added = 'added';
    case Repeated = 'repeated';
    case Wrong = 'wrong';
}
