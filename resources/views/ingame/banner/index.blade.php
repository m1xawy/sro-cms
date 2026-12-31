<html>
<head>
<style type="text/css">
html, body {margin:0px;padding:0px;}
</style>
</head>
<body>
@foreach($banners as $banner)
    @if(!empty($banner['url']))
        <a href="{{ $banner['url'] }}" target="blank"><img src="{{ $banner['image'] }}" border="0"></a>
    @else
        <img src="{{ $banner['image'] }}" border="0">
    @endif
@endforeach
</body>
</html>
