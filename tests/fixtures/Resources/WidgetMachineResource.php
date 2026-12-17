<?php

namespace Tests\Fixtures\Resources;

use Hata\Widgets\Widget;
use Hata\Widgets\WidgetEntry;

/**
 * The machines resource under the key `widget-machines`, with the header and footer widgets a test gives it.
 */
class WidgetMachineResource extends MachineResource
{
    /**
     * @var list<class-string<Widget>|WidgetEntry>
     */
    public static array $header = [];

    /**
     * @var list<class-string<Widget>|WidgetEntry>
     */
    public static array $footer = [];

    /**
     * @var list<class-string<Widget>|WidgetEntry>
     */
    public static array $recordHeader = [];

    /**
     * @var list<class-string<Widget>|WidgetEntry>
     */
    public static array $recordFooter = [];

    public function key(): string
    {
        return 'widget-machines';
    }

    public function getHeaderWidgets(): array
    {
        return self::$header;
    }

    public function getFooterWidgets(): array
    {
        return self::$footer;
    }

    public function getRecordHeaderWidgets(): array
    {
        return self::$recordHeader;
    }

    public function getRecordFooterWidgets(): array
    {
        return self::$recordFooter;
    }
}
