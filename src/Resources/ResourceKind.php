<?php

namespace Hata\Resources;

/**
 * What kind of resource a `Resource` is, which decides its routes, its permissions and its menu item: a site's own
 * model (`Site`: `<admin>/resources/<key>`, `admin.resources.*`, its permissions registered from it), one Hata ships
 * (`Core`: users and roles at `<admin>/<key>`, `admin.<key>.*`, Hata's own permissions) or a content type
 * (`Content`: `<admin>/content/<key>`, `admin.content.*`, its permissions registered by `ContentTypes`).
 */
enum ResourceKind: string
{
    case Site = 'site';
    case Core = 'core';
    case Content = 'content';
}
