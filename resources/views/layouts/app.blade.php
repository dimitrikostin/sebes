@extends('layouts.base')
@inject('vault', 'App\Security\Vault')

@section('body')
    <header class="top">
        <nav aria-label="Разделы">
            <a href="{{ route('board') }}" @if (request()->routeIs('board')) aria-current="page" @endif>Расчёт</a>
            @if ($vault->isAdmin())
                <a href="{{ route('users') }}" @if (request()->routeIs('users')) aria-current="page" @endif>Пользователи</a>
                <a href="{{ route('trash') }}" @if (request()->routeIs('trash')) aria-current="page" @endif>Корзина</a>
            @endif
        </nav>
        <div class="top-side">
            <span class="who">{{ $vault->user()->name() }}</span>
            @include('partials.theme')
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="link">Выйти</button>
            </form>
        </div>
    </header>
    <main>{{ $slot }}</main>
@endsection
