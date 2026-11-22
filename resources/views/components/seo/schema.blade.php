@props(['data'])
<script type="application/ld+json">{!! json_encode($data, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
