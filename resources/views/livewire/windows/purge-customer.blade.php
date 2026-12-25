<x-ui.window :title="__('customers.purge_heading')" submit="save">
    <p class="ui-m-0">{{ __('customers.purge_description') }}</p>

    @if ($counts !== [])
        <ul>
            @foreach ($counts as $kind => $count)
                <li>{{ __('customers.purge_counts.'.$kind, ['count' => $count]) }}</li>
            @endforeach
        </ul>
    @endif

    <x-ui.input :label="__('customers.purge_type_name', ['name' => $name])" wire:model="confirmation" autocomplete="off" />

    <x-slot:footer>
        <x-ui.button x-on:click="$dispatch('close-window')">{{ __('actions.discard') }}</x-ui.button>
        <x-ui.button type="submit" variant="danger">{{ __('customers.purge') }}</x-ui.button>
    </x-slot:footer>
</x-ui.window>
