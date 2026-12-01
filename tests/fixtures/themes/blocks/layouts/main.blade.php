<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@hataHead</head>
<body>
<header data-test="position-header">@hataBlocks('header')</header>
@yield('content')
<footer data-test="position-footer">{{ blocks('footer') }}</footer>
<div data-test="position-nowhere">@hataBlocks('nowhere')</div>
</body>
</html>
