@extends('layouts.app')
@section('title', 'Edit · '.$staff->name)
@section('breadcrumbs')
    <x-crumb :href="route('admin.staff.index')">Staff Management</x-crumb>
    <x-crumb :href="route('admin.staff.show', $staff)">{{ $staff->name }}</x-crumb>
    <x-crumb>Edit</x-crumb>
@endsection
@section('content')
    <x-page-header :title="'Edit staff: '.$staff->name" subtitle="Every change on this page is recorded in the audit log." />
    @include('admin.staff._form')
@endsection
