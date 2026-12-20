@extends('layouts.app')

@section('content')
<div class="py-5 legal-page">
    <div class="container-xl">

        <div class="text-center mx-auto mb-5" style="max-width: 720px;">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb justify-content-center mb-2 small">
                    <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                    <li class="breadcrumb-item active" aria-current="page">@yield('legal_title')</li>
                </ol>
            </nav>
            <span class="badge badge-pill badge-bus mb-2">Legal</span>
            <h1 class="display-6 fw-bold mb-2">@yield('legal_title')</h1>
            <p class="text-secondary mb-0">Last updated: 20 December 2026</p>
        </div>

        <div class="legal-notice mb-4">
            <i class='bx bx-info-circle'></i>
            <div>
                <strong>Academic project.</strong>
                SmartTrip BD is a university software project built for the Department of Computer Science &amp; Engineering, Sonargaon University.
                It is not a registered company, it does not sell real tickets, and payments run in a test (sandbox) mode only.
                This page explains how the system is designed to work.
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-3 d-none d-lg-block">
                <nav class="legal-toc" aria-label="On this page">
                    <div class="legal-toc-title">On this page</div>
                    @yield('legal_toc')
                    <div class="legal-toc-switch">
                        @yield('legal_switch')
                    </div>
                </nav>
            </div>
            <div class="col-lg-9">
                <article class="legal-body">
                    @yield('legal_body')
                </article>
            </div>
        </div>

    </div>
</div>
@endsection
