@php $logo = \App\Models\Setting::get('property_logo'); @endphp
@if($logo)
    <img src="{{ asset($logo) }}" alt="Logo" {{ $attributes }} style="object-fit:contain">
@else
    <img src="{{ asset('images/logo.png') }}" alt="Logo" {{ $attributes }} style="object-fit:contain">
@endif
