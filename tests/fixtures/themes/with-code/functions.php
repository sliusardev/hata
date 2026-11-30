<?php

namespace Themes\WithCode;

function shout(string $text): string
{
    return mb_strtoupper($text).'!';
}
