@extends('layouts.app')
@section('title', 'Add staff member')
@section('breadcrumbs')
    <x-crumb :href="route('admin.staff.index')">Staff Management</x-crumb>
    <x-crumb>Add staff member</x-crumb>
@endsection
@section('content')
    <x-page-header title="Add staff member" subtitle="For staff not yet in the KSG staff register. They sign in with a one-time code sent to their institutional email." />
    @include('admin.staff._form')
@endsection
