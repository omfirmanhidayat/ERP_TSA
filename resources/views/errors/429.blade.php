@extends('errors.layout', ['code' => '429', 'showReload' => true])

@section('title', '429 - Terlalu Banyak Permintaan')
@section('headline', 'TOO MANY REQUESTS')
@section('description', 'Permintaan dikirim terlalu cepat. Mohon tunggu beberapa saat lalu coba kembali.')
