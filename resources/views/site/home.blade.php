@extends('site.layouts.marketing')

@section('title', 'Gestão Hub — ERP Agêntico com IA em cada tela')

@section('content')
    @include('site.partials.nav')

    <main id="conteudo">
        @include('site.partials.hero')
        @include('site.partials.segments')
        @include('site.partials.platform')
        @include('site.partials.agents')
        @include('site.partials.modules')
        @include('site.partials.field')
        @include('site.partials.security')
        @include('site.partials.faq')
        @include('site.partials.contact')
    </main>

    @include('site.partials.footer')
    @include('site.partials.tenant-dialog')
@endsection
