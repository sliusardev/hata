<flux:heading level="2" class="mb-2">Stock notice</flux:heading>
<flux:text data-test="info-card-body">Target {{ $context->target }}; record {{ $record?->getKey() ?? 'none' }}; {{ $context->isCreate() ? 'creating' : 'editing' }}; language {{ $context->locale ?? 'none' }}.</flux:text>
