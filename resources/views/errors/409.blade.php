@extends('errors.layout', ['code' => '409'])

@section('action')
    {{-- target _top: Livewire zeigt Fehlerseiten in einem iframe. --}}
    <a href="{{ str_starts_with($exception->getMessage(), url('/admin')) ? $exception->getMessage() : url('/admin') }}" target="_top" class="inline-flex min-h-11 items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">{{ __('pms.errors.409.button') }}</a>
@endsection
