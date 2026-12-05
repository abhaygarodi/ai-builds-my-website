@extends('layouts.app')

@section('title', 'New website · AI Builds My Website')
@section('page-class', 'narrow')

@section('content')
    <h1>Tell us about the business</h1>
    <p class="muted">Share whatever you have — any mix is fine. We only put things on the website that we can find in what you give us or on the web, and we'll ask you when sources disagree.</p>

    <form method="POST" action="{{ route('projects.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="card">
            <h2>The basics</h2>
            <div class="two">
                <label class="field">
                    <span>Business name *</span>
                    <input type="text" name="business_name" value="{{ old('business_name') }}" required maxlength="150" placeholder="e.g. Cafe Madras">
                </label>
                <label class="field">
                    <span>City</span>
                    <input type="text" name="city" value="{{ old('city') }}" maxlength="100" placeholder="e.g. Mumbai">
                    <small>Helps us tell apart businesses with the same name.</small>
                </label>
            </div>
        </div>

        <div class="card">
            <h2>Links</h2>
            <label class="field">
                <span>Google Business / Google Maps link</span>
                <input type="text" name="google_business_url" value="{{ old('google_business_url') }}" placeholder="https://maps.app.goo.gl/…">
            </label>
            <label class="field">
                <span>Social media &amp; other links</span>
                <textarea name="links" placeholder="One per line: Instagram, Facebook, Zomato, Justdial, your old website…">{{ old('links') }}</textarea>
                <small>Some sites (Instagram, Facebook, Justdial) block apps from reading them. We'll tell you, and you can paste the useful bits instead.</small>
            </label>
        </div>

        <div class="card">
            <h2>Files</h2>
            <div class="drop">
                <strong>Price list, menu, brochure, photos</strong>
                <div class="muted small">PDF, JPG, PNG, WebP, TXT or CSV — up to 15 MB each, 20 files.</div>
                <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.md">
            </div>
            <p class="muted small" style="margin-top:10px">Photos of a printed price list or menu work too: we read the text in them. Other photos go into the site's gallery.</p>
        </div>

        <div class="card">
            <h2>Anything else?</h2>
            <label class="field">
                <span>Notes</span>
                <textarea name="notes" placeholder="Anything you'd like on the site: what you do, since when, timings, home delivery, languages spoken…">{{ old('notes') }}</textarea>
            </label>
        </div>

        <button class="btn big" type="submit">Research &amp; build my website →</button>
    </form>
@endsection
