<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Pages\Page;

/**
 * A page whose form holds tabs, for the drawing of tabs: `[a, Tabs[x[b, Section s[c]], y[Tabs[z[d]]]]]` with `d`
 * required, unless a test puts components of its own in `$components`. `$configure` adjusts the outer `Tabs`.
 */
class TabbedFormPage extends Page
{
    /**
     * @var list<Field|Section|Tabs>|null
     */
    public static ?array $components = null;

    /**
     * @var (\Closure(Tabs): void)|null
     */
    public static ?\Closure $configure = null;

    public function key(): string
    {
        return 'tabbed-form';
    }

    public function form(): array
    {
        if (self::$components !== null) {
            return self::$components;
        }

        $tabs = Tabs::make('Main')->tabs([
            Tab::make('X')->schema([TextInput::make('b'), Section::make('S')->schema([TextInput::make('c')])]),
            Tab::make('Y')->schema([
                Tabs::make()->tabs([Tab::make('Z')->schema([TextInput::make('d')->required()])]),
            ]),
        ]);

        if (self::$configure !== null) {
            (self::$configure)($tabs);
        }

        return [TextInput::make('a'), $tabs];
    }

    public function save(): void
    {
        $this->form->getState();
    }
}
