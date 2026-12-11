{{-- Laravel's generic "This action is unauthorized." reads like a fault; a message written for this page (an add-on that isn't on, say) is kept. --}}
@php
    $reason = $exception->getMessage();
    $generic = in_array($reason, ['', 'Forbidden', 'This action is unauthorized.', 'Unauthorized.', 'User does not have the right permissions.', 'User does not have the right roles.'], true);
@endphp

@extends('errors::minimal')

@section('title', __('No access'))
@section('code', '403')
@section('message', $generic ? 'This page isn’t part of your role' : $reason)
