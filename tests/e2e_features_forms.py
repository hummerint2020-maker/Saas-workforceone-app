"""Shared by the Feature Configuration suites (3.31.184/185): the page's form as a browser sends it, the section register, and the
options every section writes.
"""
import html, json, os, sys
from html.parser import HTMLParser

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import php  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-features'


class Form(HTMLParser):
    """The Features form's fields as the browser would send them."""
    def __init__(self):
        super().__init__()
        self.inside, self.data, self.area, self.select = False, [], None, None

    def handle_starttag(self, tag, a):
        a = dict(a)
        if tag == 'form':
            self.inside = True
        if not self.inside:
            return
        if tag == 'input' and a.get('name'):
            t = a.get('type', 'text')
            if t in ('checkbox', 'radio') and 'checked' not in a:
                return
            self.data.append((a['name'], a.get('value', 'on' if t == 'checkbox' else '')))
        elif tag == 'textarea' and a.get('name'):
            self.area = [a['name'], '']
        elif tag == 'select' and a.get('name'):
            self.select = [a['name'], None, None, 'multiple' in a, []]   # a multiple list sends each chosen option, or nothing
        elif tag == 'option' and self.select:
            if self.select[2] is None:
                self.select[2] = a.get('value', '')
            if 'selected' in a:
                self.select[1] = a.get('value', '')
                self.select[4].append(a.get('value', ''))

    def handle_data(self, d):
        if self.area is not None:
            self.area[1] += d

    def handle_endtag(self, tag):
        if tag == 'textarea' and self.area is not None:
            self.data.append((self.area[0], html.unescape(self.area[1])))
            self.area = None
        elif tag == 'select' and self.select:
            if self.select[3]:
                self.data += [(self.select[0], v) for v in self.select[4]]
            else:
                self.data.append((self.select[0], self.select[1] if self.select[1] is not None else self.select[2]))
            self.select = None
        elif tag == 'form':
            self.inside = False


def page_fields(sess):
    return page_fields_url(sess, PAGE)


def page_fields_url(sess, url):
    st, page, _ = sess.req(url)
    f = Form()
    # The page's own form (3.31.185: the classic page may show the new layout's offer, a small form of its own, above it).
    at = page.find('value="ews31_features_save"')
    f.feed(page[page.rindex('<form method="post"', 0, at):] if at > 0 else '')
    return f.data


REG = json.loads(php("echo wp_json_encode(\\WorkforceOne\\Settings\\FeatureSections::all());").splitlines()[-1])
OPTIONS = sorted({o for s in REG.values() for o in s['options']})


def owner(name):
    base = name.split('[')[0]
    for k, s in REG.items():
        if base in s['fields']:
            return k
    return 'whatsapp' if base.startswith('wa_') else ''


def snap():
    return json.loads(php("$n=json_decode('%s',true); $o=[]; foreach($n as $x)$o[$x]=get_option($x,null); echo wp_json_encode($o);" % json.dumps(OPTIONS)).splitlines()[-1])
