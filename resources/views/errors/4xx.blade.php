@php
    $statusCode = isset($exception) ? (string) $exception->getStatusCode() : '400';
@endphp

@extends('errors.layout', ['code' => $statusCode])

@section('title', $statusCode.' - Permintaan Bermasalah')
@section('headline', 'REQUEST ERROR')
@section('description', 'Permintaan tidak dapat diproses. Periksa kembali tautan atau data yang dikirimkan.')
