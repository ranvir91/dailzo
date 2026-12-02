{{--
    Trims Filament's default vertical whitespace so every list page shows more
    rows without scrolling — the page's own top/bottom padding, the gap
    between the header and the table, the search/filter toolbar, pagination,
    and each table row. Every selector below adds a Filament-specific class
    (fi-page, fi-ta-row, fi-ta-cell, ...) on top of the Tailwind utility
    it's trimming, so it only ever overrides that utility inside these
    Filament structures — never the same utility class used elsewhere
    (forms, cards, modals) in the panel.
--}}
<style>
    .fi-page > section.py-8 {
        padding-top: 1.25rem;
        padding-bottom: 1.25rem;
    }

    .fi-page > section.gap-y-8 {
        gap: 1.25rem;
    }

    .fi-resource-list-records-page > .gap-y-6 {
        gap: 0.75rem;
    }

    .fi-ta-header-toolbar.py-3 {
        padding-top: 0.5rem;
        padding-bottom: 0.5rem;
    }

    .fi-ta-pagination.py-3 {
        padding-top: 0.5rem;
        padding-bottom: 0.5rem;
    }

    .fi-ta-filters-above-content-ctn.py-4 {
        padding-top: 0.625rem;
        padding-bottom: 0.625rem;
    }

    .fi-ta-row .fi-ta-cell .py-4 {
        padding-top: 0.5rem;
        padding-bottom: 0.5rem;
    }
</style>
