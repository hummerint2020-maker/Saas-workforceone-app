"""The mockup with the app's own journey styles in it: python3 docs/mockups/employee-leaving/build.py (page.html is the source, index.html what is opened)."""
import os
here = os.path.dirname(os.path.abspath(__file__))
css = open(os.path.join(here, '../../../workforce-one/assets/css/app-journey-rtl.css'), encoding='utf-8').read()
page = open(os.path.join(here, 'page.html'), encoding='utf-8').read()
open(os.path.join(here, 'index.html'), 'w', encoding='utf-8').write(page.replace('/*APP*/', css))
