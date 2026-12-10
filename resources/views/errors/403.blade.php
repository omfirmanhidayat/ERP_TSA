@php
    $customMessage = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $description = ($customMessage !== '' && $customMessage !== 'This action is unauthorized.')
        ? $customMessage
        : 'Anda tidak memiliki izin untuk membuka halaman atau menjalankan aksi ini.';
@endphp

@extends('errors.layout', ['code' => '403'])

@section('title', '403 - Akses Ditolak')
@section('headline', 'ACCESS DENIED')
@section('description', $description)
