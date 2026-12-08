@php
    /** @var list<array{name: string, slug: string, rooms: list<array{name: string, slug: string}>}> $categories */
@endphp
<article id="seo-landing-server" class="seo-landing border-t border-neutral-800 bg-neutral-950 text-white">
    <div class="mx-auto max-w-6xl space-y-8 px-4 py-8 sm:py-10">
        <header class="space-y-3">
            <h1 class="text-3xl font-extrabold text-white sm:text-4xl">Blinest : {{ __('Home meta title') }}</h1>
            <p class="max-w-3xl text-base leading-relaxed text-neutral-300 sm:text-lg">{{ __('Home landing intro') }}</p>
        </header>

        @if ($categories !== [])
            <section aria-labelledby="seo-home-categories-heading" class="space-y-6">
                <h2 id="seo-home-categories-heading" class="text-xl font-bold text-white sm:text-2xl">
                    {{ __('Home landing categories heading') }}
                </h2>

                @foreach ($categories as $category)
                    <section class="space-y-3">
                        <h3 class="text-lg font-semibold">
                            <a href="{{ route('categories.show', $category['slug']) }}" class="text-white transition-colors hover:text-yellow-400">
                                {{ __('Home landing category link', ['category' => __($category['name'])]) }}
                            </a>
                        </h3>
                        <ul class="grid grid-cols-2 gap-2 sm:gap-3 md:grid-cols-3 xl:grid-cols-4">
                            @foreach ($category['rooms'] as $room)
                                <li>
                                    <a href="{{ route('rooms.show', $room['slug']) }}" class="block rounded-lg border border-neutral-800 bg-neutral-900/80 px-3 py-2 text-sm font-medium text-neutral-200 transition-colors hover:border-neutral-700 hover:text-white">
                                        {{ $room['name'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </section>
        @endif

        <p class="flex flex-wrap gap-4">
            <a href="{{ route('docs.howto') }}" class="text-yellow-400 underline-offset-2 hover:underline">{{ __('Docs howto step 2 name') }}</a>
            <a href="{{ route('rankings.index') }}" class="text-yellow-400 underline-offset-2 hover:underline">{{ __('View rankings') }}</a>
        </p>
    </div>
</article>
