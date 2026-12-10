@extends('errors.layout', ['code' => '500', 'showReload' => true])

@section('title', '500 - Kesalahan Server')
@section('headline', 'INTERNAL SERVER ERROR')
@section('description', 'Terjadi kendala pada server saat memproses permintaan Anda. Silakan coba beberapa saat lagi.')
