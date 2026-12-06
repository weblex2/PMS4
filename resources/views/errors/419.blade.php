@extends('errors.layout', ['code' => '419'])

@section('action')
    <a href="{{ url('/admin/login') }}" class="inline-flex min-h-11 items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">{{ __('pms.errors.419.button') }}</a>
@endsection
