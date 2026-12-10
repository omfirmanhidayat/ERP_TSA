@php
    $statusCode = isset($exception) ? (string) $exception->getStatusCode() : '500';
@endphp

@extends('errors.layout', ['code' => $statusCode, 'showReload' => true])

@section('title', $statusCode.' - Gangguan Server')
@section('headline', 'SERVER ERROR')
@section('description', 'Terjadi gangguan pada server saat memproses permintaan Anda. Silakan coba lagi sebentar lagi.')
