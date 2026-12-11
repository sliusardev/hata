<?php

namespace Hata\Tables\Concerns;

use Hata\Tables\TableView;

/**
 * The Livewire side of `{{ $this->table }}`: the component builds its `TableView` (`makeTableView()`) from its list
 * state and serves it as `$this->table` from its own `__get` (`tableView()`), since a component that also has a form
 * (`InteractsWithForm`, which serves `form`) can have only one `__get`. Built on each read: drawing it reads the
 * records the component keeps for the request.
 */
trait InteractsWithTable
{
    /**
     * The table of the component's records, ready to draw.
     */
    abstract protected function makeTableView(): TableView;

    /**
     * What `$this->table` returns.
     */
    protected function tableView(): TableView
    {
        return $this->makeTableView();
    }
}
