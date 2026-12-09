---
title: "index follows goIndex link"
---

[Story Docs](index.md)

# index follows goIndex link

Starts at the index page and follows its goIndex link.

**Notes**

- **role**: Guest
- **help**: [BEAR.Sunday tutorial](https://bearsunday.github.io/manuals/1.0/en/tutorial.html)

**Diagram**

[`flow-greeting`](https://bearsunday.github.io/BEAR.DevTools/stories/alps.json.html?tag=flow-greeting&tagOnly=1&label=title)

<iframe src="https://bearsunday.github.io/BEAR.DevTools/stories/alps.json.html?tag=flow-greeting&amp;tagOnly=1&amp;label=title&amp;embed=1" title="ALPS Diagram: flow-greeting" loading="lazy" style="display:block;width:100%;height:120px;border:0;margin-bottom:16px"></iframe>

**Flow**

/<br>
/ `200`

**Story URI**

```text
page://self/index#link=self:goIndex
```

<details open markdown="1"><summary>Semantic Log (22 lines)</summary>

```text
link_request get 'page://self/index#link=self:goIndex'
├── uri: page://self/index
├── method: GET
├── links[0]: self:goIndex
├── resource_request get 'page://self/index'
│   ├── uri: page://self/index
│   ├── method: GET
│   ├── replayable: true
│   └── close resource_response
│       ├── code: 200
│       └── durationMs: [volatile]
├── resource_request get 'page://self/index?name=BEAR'
│   ├── uri: page://self/index
│   ├── method: GET
│   ├── params.name: BEAR
│   ├── replayable: true
│   └── close resource_response
│       ├── code: 200
│       └── durationMs: [volatile]
└── close link_response
    ├── code: 200
    └── durationMs: [volatile]
```

</details>

<details markdown="1"><summary>HTTP Log (API, 2 requests)</summary>

```text
curl -s -i 'http://127.0.0.1:8080/index'

HTTP/1.1 200 OK
Host: 127.0.0.1:8080
Content-Type: application/hal+json

{
    "greeting": "Hello BEAR.Sunday",
    "_links": {
        "self": {
            "href": "/index"
        },
        "goIndex": {
            "href": "/index?name=BEAR"
        }
    }
}


curl -s -i 'http://127.0.0.1:8080/index?name=BEAR'

HTTP/1.1 200 OK
Host: 127.0.0.1:8080
Content-Type: application/hal+json

{
    "greeting": "Hello BEAR",
    "_links": {
        "self": {
            "href": "/index?name=BEAR"
        },
        "goIndex": {
            "href": "/index?name=BEAR"
        }
    }
}
```

</details>

<details markdown="1"><summary>HTTP Log (HTML, 2 requests)</summary>

```text
curl -s -i -H 'Sec-Fetch-Site: same-origin' 'http://127.0.0.1:8080/index'

HTTP/1.1 200 OK
Host: 127.0.0.1:8080
Content-Type: text/html; charset=UTF-8

<!doctype html>
<html>
<body>
    <h1>Hello BEAR.Sunday</h1>
    <a href="/index?name=BEAR" rel="goIndex">Greet BEAR</a>
</body>
</html>


curl -s -i -H 'Sec-Fetch-Site: same-origin' 'http://127.0.0.1:8080/index?name=BEAR'

HTTP/1.1 200 OK
Host: 127.0.0.1:8080
Content-Type: text/html; charset=UTF-8

<!doctype html>
<html>
<body>
    <h1>Hello BEAR</h1>
    <a href="/index?name=BEAR" rel="goIndex">Greet BEAR</a>
</body>
</html>
```

</details>
