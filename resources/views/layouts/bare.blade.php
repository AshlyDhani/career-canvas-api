{{--
    A page with no site chrome: no header, footer, account dialog or scripts.
    Used by pages that are shown inside another website's <iframe>.
--}}
<!DOCTYPE html>
<html lang="en" @yield('html-attributes')>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('seo.site.name'))</title>
    <meta name="robots" content="@yield('robots', 'noindex, follow')">
    @stack('head')
</head>
<body>
@yield('content')
</body>
</html>
