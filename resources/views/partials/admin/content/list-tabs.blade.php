{{-- Blocks list only; removed in roadmap item 7. --}}
{{-- The status tabs of a list of records (ListsEntries), each with its count: the shared partials/admin/lists/tabs,
     with All and Trash alone for a type without publication. Needs $counts, $tab, $publishes and $label. --}}
@include('hata::partials.admin.lists.tabs', [
    'tabs' => array_values(array_filter(Hata\Support\Content\EntryListQuery::TABS, fn (string $tabKey): bool => $publishes || in_array($tabKey, ['all', 'trash'], true))),
    'labelPrefix' => 'hata::content.list.tabs.',
])
