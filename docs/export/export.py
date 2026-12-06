# Export PDF mis en forme du cahier des charges et du suivi de conformité, pour les relectures
# hors de l'équipe technique : pas de mention de GitHub ni de la procédure de modification.
# Usage : python3 docs/export/export.py (demande pandoc et google-chrome sur la machine).
import pathlib, re, subprocess, tempfile

here = pathlib.Path(__file__).resolve().parent
docs = here.parent
repo = docs.parent
work = pathlib.Path(tempfile.mkdtemp(prefix='export-pdf-'))

STATUS = {'✅': ('fait', 'Fait'), '🟡': ('partiel', 'Partiel'), '❌': ('afaire', 'À faire'), '⏸': ('attente', 'En attente')}

COMMON = [
    ('§14 Organisation GitHub', '§14 Code source'),
    ('## 14. Organisation GitHub', '## 14. Code source et organisation'),
    ("Open source, dans une *organisation* GitHub appartenant à l'association", "Open source, dans un dépôt de code appartenant à l'association"),
    ('déploiement automatisé depuis GitHub', 'déploiement automatisé depuis le dépôt de code'),
    ('Une **organisation GitHub** « lepanierdesaravis » (gratuite)', 'Un **compte d\'organisation** « lepanierdesaravis » sur la plateforme qui héberge le code (gratuit)'),
    ('**Faire évoluer ce document.** Ce fichier est la seule version du cahier des charges. On le modifie sur GitHub (crayon ✏️, puis « Create a new branch and start a pull request »), et la modification est relue avant d\'être fusionnée.',
     '**Faire évoluer ce document.** Ce document est la seule version du cahier des charges. Chaque modification est relue avant d\'être intégrée.'),
    ('[04-suivi-conformite.md](04-suivi-conformite.md)', 'le document « Suivi de conformité »'),
    ('[cahier des charges](02-cahier-des-charges.md)', 'cahier des charges'),
    ('numéro du ticket GitHub (`#12`)', 'numéro du ticket (`#12`)'),
    ('## 13 et 14. Hébergement et GitHub', '## 13 et 14. Hébergement et code source'),
    ('Organisation GitHub de l\'association', 'Organisation de l\'association pour le code source'),
    ('sur le prototype (commit `ad05ad9`, plus les retours du 16/11/2026 : ', 'sur le prototype, avec les retours du 16/11/2026 ('),
    ('| ✅ | Fait : la', '| ✅ | La'), ('| 🟡 | Partiel : une', '| 🟡 | Une'), ('| ❌ | À faire |', '| ❌ | Exigence pas encore traitée |'),
    ('| ⏸ | En attente d\'une décision', '| ⏸ | Attend une décision'),
]


def prepare(text, title, subtitle):
    text = text.split('\n', 1)[1]  # le titre passe sur la couverture
    for old, new in COMMON:
        text = text.replace(old, new)
    assert 'github' not in text.lower(), [l for l in text.splitlines() if 'github' in l.lower()]
    for emoji, (cls, label) in STATUS.items():
        text = text.replace(f'| {emoji} |', f'| <span class="etat {cls}">{label}</span> |')
        text = text.replace(f': {emoji} ', f': <span class="etat {cls}">{label}</span> ')
    text = re.sub(r'^((?![ \t]*[-*\d|]).+)\n(- )', r'\1\n\n\2', text, flags=re.M)  # pandoc veut une ligne vide avant une liste
    text = text.replace('✔', '<span class="oui">✓</span>')
    text = re.sub(r'\*\*((?:[A-Z]{1,3})-\d{2})\*\*', r'<span class="req">\1</span>', text)
    text = re.sub(r'`((?:[A-Z]{1,3})-\d{2})`', r'<span class="req">\1</span>', text)
    return f'---\ntitle: "{title}"\nsubtitle: "{subtitle}"\nlang: fr\n---\n\n' + text


def build(src, name, title, subtitle, running):
    md = work / f'{name}.md'
    md.write_text(prepare((docs / src).read_text(), title, subtitle))
    html = work / f'{name}.html'
    subprocess.run(['pandoc', str(md), '-f', 'markdown+raw_html-implicit_figures', '-s', '--toc', '--toc-depth=2',
                    '--template', str(here / 'template.html'), '-V', f'running={running}',
                    '-V', f'logo={repo / "public/images/logo-600.png"}', '-V', f'css={here / "style.css"}',
                    '-o', str(html)], check=True)
    out = docs / f'{name}.pdf'
    subprocess.run(['google-chrome', '--headless', '--no-pdf-header-footer', '--virtual-time-budget=15000',
                    f'--print-to-pdf={out}', f'file://{html}'], check=True, capture_output=True)
    print(out.relative_to(repo))


MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']


def long_date(d):
    day, month, year = d.split('/')
    return f'{int(day)} {MOIS[int(month) - 1]} {year}'


# Version et dates lues dans les documents : « # Cahier des charges (v1.2 – 16/11/2026) », « *État au 16/11/2026 ».
version, cdc_date = re.search(r'\(v([\d.]+) – (\d\d/\d\d/\d{4})\)', (docs / '02-cahier-des-charges.md').read_text()).groups()
suivi_date = re.search(r'État au (\d\d/\d\d/\d{4})', (docs / '04-suivi-conformite.md').read_text()).group(1)

build('02-cahier-des-charges.md', '02-cahier-des-charges', 'Cahier des charges',
      f'Version {version} · {long_date(cdc_date)}', f'Cahier des charges · v{version}')
build('04-suivi-conformite.md', '04-suivi-conformite', 'Suivi de conformité',
      f'État au {long_date(suivi_date)}, au regard du cahier des charges v{version}', f'Suivi de conformité · {suivi_date}')
