# Screenshots

The documentation UI, showing a fictional bookshop API defined in
[`demo.php`](demo.php). The main README uses these images.

## An endpoint

Request body, responses, code samples and try-it-out on one page.

| Dark | Light |
|------|-------|
| ![Endpoint page, dark theme](endpoint-dark.png) | ![Endpoint page, light theme](endpoint-light.png) |

## Try it out

![Try-it-out panel showing a 200 response](try-it-out.png)

## Search

Press `⌘K` (or `Ctrl+K`) anywhere.

![Command palette listing matching endpoints](search.png)

## Schemas

![Schema page listing the fields of a Book and the endpoints that use it](schema.png)

## Overview

![Overview page with endpoint, group and schema counts](overview.png)

## On a phone

<img alt="Endpoint page on a phone" src="mobile.png" width="320">

## Updating them

After changing the UI, regenerate every image:

```bash
composer install
node docs/screenshots/capture.mjs
```

This needs Node 22+ and Chrome, and port 8123 free. Set `CHROME` to the browser
binary if it is not in the default macOS location. To browse the demo yourself:

```bash
php -S localhost:8123 docs/screenshots/demo.php
# then open http://localhost:8123/docs
```
