<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="h-page mb-0">Stok di Rumah</h1>
        <select wire:model.live="sort" class="input w-auto" aria-label="Urutkan">
            <option value="days_left">Paling cepat habis</option>
            <option value="cycle">Paling sering dibeli</option>
            <option value="name">Nama</option>
        </select>
    </div>
    <p class="text-sm text-stone-500">Tekan <b>Habis</b> saat barang di rumah habis. Dari situ aplikasi belajar berapa lama tiap barang bertahan.</p>

    <div class="card overflow-x-auto p-0">
        <table class="table-x">
            <thead>
                <tr class="[&>th]:px-4">
                    <th>Barang</th>
                    <th>Biasanya habis</th>
                    <th>Perkiraan sisa</th>
                    <th>Butuh / bulan</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr wire:key="s-{{ $row['product']->id }}" class="[&>td]:px-4">
                        <td>
                            <p class="font-medium">{{ $row['product']->name }}</p>
                            <p class="text-xs text-stone-500">Terakhir beli {{ $row['last_purchase']->translatedFormat('j M') }}</p>
                        </td>
                        <td class="whitespace-nowrap">{{ $row['cycle_days'] ? 'tiap '.qty($row['cycle_days']).' hari' : '—' }}</td>
                        <td>
                            @if ($row['is_out'])
                                <span class="badge bg-red-100 text-red-700">Habis</span>
                            @elseif ($row['days_left'] === null)
                                <span class="text-xs text-stone-400">belum cukup data</span>
                            @elseif ($row['days_left'] <= 3)
                                <span class="badge bg-amber-100 text-amber-800">{{ $row['days_left'] }} hari</span>
                            @else
                                <span class="badge bg-stone-100 text-stone-700">{{ $row['days_left'] }} hari</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">{{ $row['monthly_need'] ? qty($row['monthly_need']).' '.$row['product']->unit : '—' }}</td>
                        <td class="text-right">
                            @if ($row['is_out'])
                                <button wire:click="undoOut({{ $row['product']->id }})" class="text-xs text-stone-500 hover:underline">Batal</button>
                            @else
                                <button wire:click="markOut({{ $row['product']->id }})" class="btn-ghost text-xs">Habis</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($rows->isEmpty())
            <p class="p-4 text-sm text-stone-500">Belum ada data. Mulai dari <a class="text-teal-700 underline" href="{{ route('belanja') }}" wire:navigate>catat belanja</a>.</p>
        @endif
    </div>

    @if ($neverBought->isNotEmpty())
        <p class="text-xs text-stone-500">Belum pernah dibeli: {{ $neverBought->join(', ') }}.</p>
    @endif
</div>
