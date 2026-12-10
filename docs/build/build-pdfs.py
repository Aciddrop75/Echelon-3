#!/usr/bin/env python3
"""Build docs/Echelon-3-Install-Guide.pdf and docs/Echelon-3-Update-Guide.pdf from INSTALL.md and UPDATE.md.

Needs: python3, 'markdown-it-py' and 'playwright' with Chromium  (pip install markdown-it-py playwright; playwright install chromium)
Run from anywhere:  python3 docs/build/build-pdfs.py
Images are embedded; relative links to other repository files become GitHub links so they work inside a PDF.
"""
import base64, html, mimetypes, pathlib, re, sys
from markdown_it import MarkdownIt
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
DOCS = HERE.parent
REPO = 'https://github.com/Aciddrop75/Echelon-3'
BLOB = REPO + '/blob/master/'
GUIDES = [
    ('INSTALL.md', 'Echelon-3-Install-Guide.pdf', 'Echelon 3 Install Guide'),
    ('UPDATE.md', 'Echelon-3-Update-Guide.pdf', 'Echelon 3 Update Guide'),
]


def data_uri(path):
    mime = mimetypes.guess_type(path.name)[0] or 'application/octet-stream'
    return 'data:%s;base64,%s' % (mime, base64.b64encode(path.read_bytes()).decode())


def fix_links(page):
    def repl(m):
        url = m.group(2)
        if url.startswith(('http://', 'https://', 'mailto:', '#')):
            return m.group(0)
        if url.startswith('images/'):
            return m.group(0)
        clean = url
        if clean.startswith('../'):
            target = clean[3:]
        else:
            target = 'docs/' + clean
        return '%s"%s"' % (m.group(1), BLOB + target)
    return re.sub(r'(<a href=)"([^"]+)"', repl, page)


def embed_images(page):
    def repl(m):
        p = DOCS / m.group(1)
        if not p.is_file():
            sys.exit('missing image: %s' % p)
        return 'src="%s"' % data_uri(p)
    return re.sub(r'src="(images/[^"]+)"', repl, page)


def build(src, out, title, browser):
    text = (DOCS / src).read_text(encoding='utf-8')
    md = MarkdownIt('commonmark').enable('table')
    tokens = md.parse(text)
    seen = {}
    for i, t in enumerate(tokens):                       # GitHub-style heading ids, so the same #links work in the MD and the PDF
        if t.type == 'heading_open':
            plain = ''.join(c.content for c in tokens[i + 1].children if c.type in ('text', 'code_inline'))
            slug = re.sub(r'[^\w\- ]', '', plain.lower()).replace(' ', '-')
            n = seen.get(slug, 0); seen[slug] = n + 1
            t.attrSet('id', slug if n == 0 else '%s-%d' % (slug, n))
    body = md.renderer.render(tokens, md.options, {})
    ids = set(re.findall(r'\sid="([^"]+)"', body))
    bad = [a for a in re.findall(r'href="#([^"]+)"', body) if a not in ids]
    if bad:
        sys.exit('%s: links to missing anchors: %s' % (src, bad))
    body = fix_links(body)
    body = embed_images(body)
    body = body.replace('<li>[ ]', '<li><input type="checkbox" disabled> ')
    css = (HERE / 'guide.css').read_text(encoding='utf-8')
    page = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>%s</title><style>%s</style></head><body>%s</body></html>' % (html.escape(title), css, body)
    tmp = HERE / ('_' + src + '.html')
    tmp.write_text(page, encoding='utf-8')
    pg = browser.new_page()
    pg.goto(tmp.as_uri())
    pg.wait_for_load_state('load')
    footer = ('<div style="width:100%%;font-family:Inter,Arial,sans-serif;font-size:7.5pt;color:#6b7280;padding:0 18mm;display:flex;justify-content:space-between">'
              '<span>%s &middot; Echelon 3.2.2</span><span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span></div>' % html.escape(title))
    pg.pdf(path=str(DOCS / out), format='A4', print_background=True, display_header_footer=True,
           header_template='<div></div>', footer_template=footer,
           prefer_css_page_size=True, outline=True, tagged=True)
    pg.close()
    tmp.unlink()
    print('wrote', DOCS / out)


with sync_playwright() as p:
    b = p.chromium.launch()
    for g in GUIDES:
        build(*g, b)
    b.close()
