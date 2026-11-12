@extends('errors.layout')
@section('code', '403')
@section('heading', 'Akses ditolak')
@section('message')
{{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses ke halaman ini.' }}
@endsection
