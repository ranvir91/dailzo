<div class="flex flex-wrap justify-center gap-4">
    @forelse ($imageUrls as $url)
        <img
            src="{{ $url }}"
            alt="{{ $productName }}"
            class="max-h-[70vh] max-w-full rounded-lg border border-gray-200 object-contain dark:border-gray-700"
        />
    @empty
        <p class="text-gray-500 dark:text-gray-400">No image uploaded for this product.</p>
    @endforelse
</div>
