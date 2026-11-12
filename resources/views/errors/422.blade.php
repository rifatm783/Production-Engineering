@extends('errors.layout')
@section('code', '422')
@section('heading', 'Permintaan tidak dapat diproses')
@section('message')
{{ $exception->getMessage() ?: 'Data tidak valid.' }}
@endsection
