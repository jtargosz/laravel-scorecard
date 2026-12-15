<div>
    @dump($user)
    {{-- @dd($user) --}}
    {{ dd($order) }}
    @@dump($escaped)
    {{-- scorecard-ignore debug-calls-left: shown only to admins --}}
    @dd($admin)
    @{{ dump($vue) }}
    @verbatim
        <div>{{ dd($vue) }}</div>
        @dump($vue)
    @endverbatim
    {{ dump($after) }}
</div>
