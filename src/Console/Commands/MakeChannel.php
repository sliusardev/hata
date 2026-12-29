<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('hata:channel
    {name : The name of the channel, such as Discord or Viber}')]
#[Description('Create a channel, a way for messages (a public form\'s) to leave the site: its class in app/Hata/Channels and its config entry')]
class MakeChannel extends MakeListedClass
{
    protected function thing(): string
    {
        return 'channel';
    }

    protected function suffix(): string
    {
        return 'Channel';
    }

    protected function folder(): string
    {
        return 'Channels';
    }

    protected function stub(): string
    {
        return 'channel.stub';
    }

    protected function listedIn(): array
    {
        return ['channels', 'classes'];
    }

    protected function taken(): array
    {
        return Hata::channels()->types();
    }

    protected function next(): array
    {
        return [
            'Write its fields in schema() and the sending in send().',
            'It is in "Add channel" at /'.config('hata.panel.path').'/channels; "Send a test" there tries it.',
        ];
    }
}
