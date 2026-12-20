# Robustness or Artifact? (PHP edition)

[![Backend CI](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/backend-ci.yml/badge.svg)](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/backend-ci.yml)
[![Frontend CI](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/frontend-ci.yml/badge.svg)](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/frontend-ci.yml)
[![Integration E2E](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/integration-e2e.yml/badge.svg)](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/integration-e2e.yml)
[![Research reproduction](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/research-ci.yml/badge.svg)](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/research-ci.yml)
[![GitHub Pages](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/pages.yml/badge.svg)](https://github.com/mutwassim/Robustness-or-Artifact-PHP/actions/workflows/pages.yml)

**Re-examining adversarial URL perturbation results on the PhiUSIIL phishing dataset, with a full-stack demo of the reproduced model.**

We reproduce a 2026 phishing URL detection study and show its results come from a dataset flaw: every safe URL in PhiUSIIL is a bare `https://www` homepage. A one-line rule scores 99.6%, matching trained models; real URL-only accuracy is about 86%, and the reported attack robustness hides real weaknesses. We propose fairer ways to test phishing detectors.

This repository packages the reproduced **character TF-IDF + Logistic Regression** models as a web application with a **PHP 8.3 REST API** and an **Angular** interface, and runs the full DevOps pipeline: decoupled GitHub Actions CI with an end-to-end quality gate, multi-stage Docker images and Docker Compose, deployment to **AWS EC2** with **Ansible**, and the research paper in LaTeX (`paper/`).

> The PHP API serves the same trained models as the original Flask version. Training and research stay in Python (`ml/`, `experiments/`); `ml/export_model.py` exports the fitted weights to PHP, and a parity test suite checks that PHP returns the same probabilities (to 1e-9) and the same attack mutations as the Python code.

---

## Contents

- [Background](#background)
- [Key findings](#key-findings)
- [Reproduction of the original paper](#reproduction-of-the-original-paper)
- [Method](#method)
- [Reproduce the results](#reproduce-the-results)
- [Web application](#web-application)
- [Run locally](#run-locally)
- [Tests and CI/CD](#tests-and-cicd)
- [Deploy on AWS EC2 with Ansible](#deploy-on-aws-ec2-with-ansible)
- [Paper (LaTeX)](#paper-latex)
- [API reference](#api-reference)
- [Repository structure](#repository-structure)
- [Roadmap](#roadmap)
- [Limitations](#limitations)
- [Acknowledgements](#acknowledgements)
- [Citation](#citation)
- [Authors](#authors)

---

## Background

This project starts from the following paper:

> Ahamed, T., Kakon, S. C., Al Farid, F., Uddin, J., & Abdul Karim, H. B. (2026).
> *An integrated evaluation protocol for adversarial robustness, generalization, and explanation stability in URL-based phishing detection.*
> Frontiers in Computer Science, 8, 1834407. https://doi.org/10.3389/fcomp.2026.1834407

The paper trains phishing URL classifiers on the **PhiUSIIL** dataset, reports 99.6–99.8% accuracy, and shows that the models collapse under simple URL changes such as adding a `login.` subdomain.

**Dataset:** PhiUSIIL Phishing URL Dataset (Prasad & Chandra, 2024), UCI Machine Learning Repository, id 967, licensed CC BY 4.0.
https://archive.ics.uci.edu/dataset/967/phiusiil+phishing+url+dataset

---

## Key findings

| # | Finding | Evidence |
|---|---------|----------|
| 1 | The benign class is a single template | 100% of safe URLs match `https://www.domain.tld` with no path, vs 1.03% of phishing URLs |
| 2 | A trivial rule nearly matches the published models | Regex rule: **0.9958** accuracy vs Logistic Regression 0.9957 (McNemar p = 0.83, no difference) and XGBoost 0.9971 (p = 1.1 × 10⁻⁵: XGBoost is better, by 0.13 points) |
| 3 | Models mostly learned the template | The original model catches only **29.7%** of phishing URLs that look like the template |
| 4 | Real URL-only signal is much weaker | Template-neutral model: **0.8647** accuracy, 0.9159 AUROC |
| 5 | Apparent robustness is blindness to lookalikes | Under TLD-swap and typo attacks, lookalike domains of safe sites are accepted as safe 100% of the time |
| 6 | The subdomain collapse is a false-alarm cascade | Phishing recall stays at 1.00 while safe-URL accuracy drops to 0.0003; real subdomains appear in 2.88% of safe vs 54.34% of phishing URLs |
| 7 | A real evasion attack is hidden | Moving phishing domains to `.com/.net/.org/.co` lowers template-neutral phishing recall from 0.7254 to 0.6142 |
| 8 | Typosquatting goes undetected | Typo variants of legitimate domains are accepted as safe by both models |

| 9 | The rule and Logistic Regression are statistically indistinguishable; XGBoost adds little | LR: 46 vs 43 discordant pairs, p = 0.83, and 0.9958 ± 0.0002 for both over 5 seeds. XGBoost beats the rule on 74 vs 29 URLs, yet still misses 49% of template-like phishing (recall 0.51 [0.43, 0.59], n = 145) |
| 10 | **Template mimicry defeats the model (new attack)** | Rewriting phishing URLs as `https://www.<same host>` drops phishing recall from 0.9895 to **0.1759**: 82% evade without changing the domain. The template-neutral model is unaffected (0.7254) |
| 11 | Host-disjoint splits still leak registered domains | 7,667 of 34,354 test URLs share a registered domain with training. On a registered-domain-disjoint split the rule beats the model (0.9954 vs 0.9938, McNemar p = 8.5 × 10⁻⁷) and template mimicry lets 91% of phishing through |
| 12 | A page feature leaks the label too | `URLSimilarityIndex` = 100 for 100% of safe vs 0.78% of phishing rows; that single comparison scores 0.9967 accuracy |

All numbers come from `experiments/` on the host-disjoint test split (n = 34,354), with bootstrap 95% CIs and 5 seeds; full tables in [`results/REPORT.md`](results/REPORT.md). XGBoost, BERT and the external debiased set are run with the same scripts (see [Reproduce the results](#reproduce-the-results)).

---

## Reproduction of the original paper

| Model | Our test accuracy | Paper (95% CI) |
|-------|-------------------|----------------|
| XGBoost | 0.9972 | 0.9974 [0.9968, 0.9979] |
| Logistic Regression | 0.9957 | 0.9962 [0.9956, 0.9968] |

Our subdomain-attack results (0.469 / 0.414 / 0.410 at depths 1–3) also reproduce the paper's reported collapse (0.490 / 0.436 / 0.432).

---

## Method

- **Data:** PhiUSIIL URLs only. Labels inverted so that `1 = phishing`. URLs normalised (NFKC, control-character removal, lowercased scheme and host, IDNA encoding) and deduplicated, giving 235,358 URLs.
- **Split:** host-disjoint 70 / 15 / 15 using `GroupShuffleSplit` (seed 1337): 164,901 / 36,103 / 34,354.
- **Features:** character 3–5-gram TF-IDF (`min_df = 3`).
- **Models:** Logistic Regression (L2, C = 1.0) and XGBoost (300 trees, depth 6, learning rate 0.1), matching the paper.
- **Template-neutral input ("host-only"):** keeps only the host and removes every `www` label, so safe and phishing URLs share the same form.
- **Attacks:** subdomain injection, typo, TLD swap and homoglyph at depths 1–3, implemented from the paper's description. Padding and path attacks cannot be evaluated fairly on PhiUSIIL, because no safe URL has a path.
- **Metrics:** accuracy, F1 and AUROC, plus per-class phishing recall (evasion) and benign accuracy (false alarms).

---

## Reproduce the results

Every number in the paper and in the web app's **Research results** tab is produced by the scripts in [`experiments/`](experiments/README.md) and stored in `results/*.json`:

```powershell
python -m pip install -r experiments/requirements.txt
python experiments/run_all.py     # audit, clean results with CIs, attacks, eTLD+1 check, report (~10 min)
```

| Script | What it produces |
| --- | --- |
| `01_audit.py` | Benign/phishing structure, template rule, single-feature leakage |
| `02_clean.py` | Rule vs. models, bootstrap CIs, McNemar, Wilson CI, 5 seeds |
| `03_attacks.py` | Per-class robustness for every attack family and depth, plus template mimicry |
| `04_etld1.py` | Registered-domain leakage and a registered-domain-disjoint split |
| `05_external.py` | External debiased test set (after `collect_external.py`); all six attack families |
| `06_bert.py` | BERT-base per-class robustness (GPU) |
| `make_report.py` | `results/REPORT.md` (paper tables) and `frontend/public/results.json` (web app) |

The attack operators live in `ml/attacks.py` and are shared by every experiment. The PHP API's `backend/src/Attacks.php` is a line-by-line port (including CPython's seeded `random`), verified against fixtures generated from the Python code, so the web app's Attack playground applies exactly the mutations behind the tables. CI re-computes the headline numbers on every push (`experiments/check_reproduction.py`) and fails if any of them drift.

---

## Web application

The deployed model is the **original-URL Logistic Regression** from the analysis, retrained by `ml/train_model.py` with exactly the notebook's preprocessing and split, plus the **template-neutral host-only** model.

| Item | Value |
| --- | --- |
| Input | 1 field: `URL` (string, max 2,048 characters) |
| Pipeline | URL normalisation → char 3–5-gram TF-IDF → Logistic Regression |
| Trained artifacts | `ml/models/model_bundle.joblib`, `ml/models/host_only_bundle.joblib` (scikit-learn) |
| Served by | PHP 8.3 (`backend/`), from weights exported by `ml/export_model.py` to `backend/models/*.php` |
| Output | `Legitimate` / `Phishing` + phishing probability, for both models |
| Test results | Original: accuracy 0.9957 · F1 0.9947 · AUROC 0.9988. Host-only: 0.8647 · 0.8147 · 0.916 |

The interface has three tabs:

- **Check a URL**: both models' verdicts for any URL.
- **Attack playground**: apply any attack from the paper (subdomain, typo, TLD swap, homoglyph, padding, path, template mimicry) at depth 1–3 and see whether each model's verdict changes. Try the preset *Phishing URL + template mimicry*.
- **Research results**: the paper's key numbers, read from `results.json`. This tab also works on the static GitHub Pages site.

### How the PHP API runs the scikit-learn model

PHP cannot load a joblib pickle, so the model is exported, not re-trained:

1. `ml/export_model.py` reads each bundle and writes `backend/models/<model>.php`: every character n-gram with its IDF weight and LR coefficient (399,400 and 260,948 n-grams).
2. `backend/src/Model.php` repeats scikit-learn's steps: normalise → (host only) → lower-case → char 3–5-grams → tf·idf → L2 norm → w·x + b → sigmoid.
3. OPcache compiles the weight arrays once and shares them between requests: a prediction takes about 1 ms.

`backend/tests/ParityTest.php` checks the PHP code against `backend/tests/fixtures/parity.json`, written by `ml/make_fixtures.py` from the Python originals: 28 URLs (probabilities within 1e-9, normalisation identical) and 380 seeded attack mutations (identical).

### Architecture

```
Browser (Angular, http://localhost:4200)
      │  POST /api/predict  {"URL": "..."}
      ▼
Nginx (frontend container) / ng serve proxy
      │  /api/* → PHP API
      ▼
PHP 8.3 + Apache (backend container, :8080 on the host)
      │  validate → normalise → TF-IDF → Logistic Regression (exported weights, OPcache)
      ▼
JSON prediction  ──►  Angular result panel

Git push ──► GitHub Actions: backend CI · frontend CI · research reproduction · integration E2E gate
         └─► GitHub Pages: static Angular interface only
Ansible ──► AWS EC2 (Ubuntu): Docker + Compose → same two containers, public on port 80
```

> **Deployment boundary:** GitHub Pages hosts the Angular interface only and cannot make predictions. Live predictions run locally, in Docker Compose, or on the EC2 deployment.

---

## Run locally

### Requirements

- PHP 8.2+ with the `intl` and `mbstring` extensions, Composer (only for tests)
- Python 3.11 (training, model export, experiments)
- Node.js 26, npm 12, Git
- Commands below are for Windows PowerShell unless stated

### One-time setup (project root)

```powershell
python -m venv venv
.\venv\Scripts\Activate.ps1
python -m pip install -r ml\requirements.txt
python ml\export_model.py              # writes backend\models\original.php and host_only.php
cd frontend; npm install; cd ..
npm install -g @angular/cli
```

The trained model bundles are in `ml/models/`. To retrain them from scratch, run `python ml\train_model.py`, then `python ml\export_model.py` and `python ml\make_fixtures.py`.

### Start the app (two terminals)

**Terminal 1 – PHP API (backend folder):**
```powershell
cd backend
php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.memory_consumption=512 -d opcache.interned_strings_buffer=64 -S 127.0.0.1:8080 -t public public/index.php
```
(or `composer serve`). Check it: http://127.0.0.1:8080/health

**Terminal 2 – Angular (frontend folder):**
```powershell
cd frontend
ng serve --open --proxy-config proxy.conf.json
```

Open http://localhost:4200, paste a URL or click an example, and select **Run local prediction**. `proxy.conf.json` forwards `/api/*` to the PHP API. The API also sends CORS headers for the origins in `CORS_ALLOWED_ORIGINS` (default `http://localhost:4200`), so it can be called directly from the browser.

### Run with Docker Compose

Requires Docker Desktop (running). From the project root:

```powershell
Copy-Item .env.example .env          # ports and CORS origins
docker compose up -d --build         # build both images and start them
docker compose ps                    # both containers should show Up (healthy)
docker compose down                  # stop and remove the containers
```

Open http://localhost:4200. Nginx serves the built Angular app and forwards `/api/*` to the PHP container. The PHP API is also published at http://localhost:8080/health.

| File | Purpose |
| --- | --- |
| `backend/Dockerfile` | Multi-stage: Python exports the model to PHP, then a `php:8.3-apache` runtime with `intl` and OPcache (no Python in the final image) |
| `backend/docker/` | PHP (OPcache) and Apache settings |
| `frontend/Dockerfile` | Multi-stage: Node 26 builds Angular, Nginx serves it |
| `frontend/nginx.conf` | Serves the app and proxies `/api/` to the backend |
| `compose.yaml` | Runs both services; the frontend starts once the backend health check passes |
| `.dockerignore`, `frontend/.dockerignore` | Keep the dataset, `venv`, `node_modules`, caches and Git metadata out of the build context |
| `.env.example` | Ports and CORS settings; copy to `.env` |

The backend image is built from the repository root (it needs `ml/`), so the root `.dockerignore` is an allow-list. The full dataset is never copied into an image.

### Running the research analysis

Open `phishing_xgboost_bert.ipynb` (Google Colab recommended, GPU for BERT) and run all cells. Requirements: Python 3.9+, about 8 GB RAM, and:

```bash
pip install ucimlrepo xgboost scikit-learn pandas tldextract transformers accelerate
```

Quick check of the template rule:

```python
import pandas as pd
from ucimlrepo import fetch_ucirepo

data = fetch_ucirepo(id=967)
df = data.data.features[['URL']].copy()
df['label'] = 1 - data.data.targets['label'].values   # 1 = phishing

tmpl = df['URL'].str.match(r'^https://www\.[^/?#]+/?$')
print(pd.crosstab(df['label'], tmpl, normalize='index'))
```

The benign row (label 0) shows about 100% in the `True` column.

---

## Tests and CI/CD

```powershell
cd backend; composer install; vendor\bin\phpunit; cd ..   # PHP: API contract, attack operators, PHP vs Python parity
python -m pytest -q ml\tests                               # Python attack operators
python ml\test_pipeline.py                                 # direct inference from the joblib bundle
```

| Workflow | Trigger | What it does |
| --- | --- | --- |
| `backend-ci.yml` – Backend CI | Changes in `backend/` or `ml/` | Exports the models, checks the parity fixtures are current, `php -l`, PHPUnit, then serves the API and calls it over HTTP |
| `frontend-ci.yml` – Frontend CI | Changes in `frontend/` | `npm ci`, Angular unit tests, production build, build artifact |
| `research-ci.yml` – Research reproduction | Changes in `ml/`, `experiments/`, `results/` | Python operator tests; downloads PhiUSIIL and fails if any headline number drifts (`experiments/check_reproduction.py`) |
| `integration-e2e.yml` – Integration E2E (quality gate) | Every push and pull request | Builds both images, `docker compose up --wait`, smoke-tests UI, `/api/health`, `/api/predict`, `/api/attack`, `results.json`, CORS; runs the Ansible monitoring playbook twice and fails unless the second run reports `changed=0` |
| `pages.yml` – GitHub Pages | Push to `main` | Builds Angular with the repository name as base href and deploys it |

Each workflow reports its own status, so a frontend failure does not hide a backend result. Path filters keep the backend and frontend pipelines independent; the E2E gate always runs.

---

## API reference

| Method | Path | Body | Response |
| --- | --- | --- | --- |
| GET | `/health` | none | `status`, `features`, `task`, `model_version`, `models`, `attack_families`, `runtime` |
| POST | `/predict` | `{"URL": "https://..."}` | `prediction`, `is_phishing`, `phishing_probability`, `probabilities` [Legitimate, Phishing], `models` (both models' verdicts), `disclaimer` |
| POST | `/attack` | `{"URL": "...", "family": "template", "depth": 1, "seed": 1337}` | `original` and `mutated` URL with both models' verdicts, `identity` (preserving / altering), `note` |

Paths work with or without the `/api` prefix. Invalid input (not JSON, missing or extra keys, empty URL, URL over 2,048 characters) returns **HTTP 400** with an error message; unknown paths 404, wrong methods 405.

Example:

```powershell
Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8080/predict `
  -ContentType "application/json" -Body '{"URL":"http://login-apple.com/verify"}'
```

---

## Repository structure

```
.
├── backend/                    # PHP 8.3 REST API
│   ├── public/index.php        # Front controller: routing, CORS, JSON
│   ├── src/                    # Api, Model (TF-IDF + LR), UrlUtils, Attacks, PyRandom
│   ├── models/                 # Generated by ml/export_model.py (not committed)
│   ├── tests/                  # PHPUnit: API, attacks, PHP-vs-Python parity, structure
│   ├── docker/                 # php.ini (OPcache), Apache vhost
│   ├── Dockerfile              # Multi-stage: export (Python) → runtime (PHP + Apache)
│   ├── composer.json, phpunit.xml
│   └── test_payload.json
├── ml/                         # Python: training, shared URL/attack code, export
│   ├── train_model.py, export_model.py, make_fixtures.py
│   ├── url_utils.py, attacks.py
│   ├── models/*.joblib         # Trained scikit-learn bundles
│   └── tests/
├── experiments/                # Scripts that produce every result (see experiments/README.md)
├── results/                    # *.json results + REPORT.md (paper tables)
├── frontend/                   # Angular app: URL check, attack playground, research results
├── ansible/                    # inventory.ini, deploy_ec2.yml, install_monitoring.yml
├── paper/                      # LaTeX manuscript (elsarticle) + references.bib
├── docs/                       # EC2 deployment guide, environment record, model inventory
├── .github/workflows/          # backend-ci, frontend-ci, research-ci, integration-e2e, pages
├── compose.yaml, .env.example, .dockerignore
├── data/sample_inputs.csv      # Non-sensitive example URLs
├── phishing_xgboost_bert.ipynb # Research notebook
└── Robustness_or_Artifact_Research_Proposal.docx
```

The full dataset is downloaded with `ucimlrepo` and is not stored in the repository.

---

## Deploy on AWS EC2 with Ansible

One Ubuntu EC2 instance runs both containers; Ansible prepares the host, deploys the stack and manages the containers on that same instance. Full guide: [`docs/deploy-aws-ec2.md`](docs/deploy-aws-ec2.md).

```bash
# On the EC2 instance (Ubuntu 24.04), after SSH-ing in:
sudo apt-get update && sudo apt-get install -y ansible git
git clone https://github.com/mutwassim/Robustness-or-Artifact-PHP.git app && cd app
ansible-playbook -i ansible/inventory.ini ansible/deploy_ec2.yml        # Docker, Compose, swap, build, start, health check
exit   # log in again so the docker group applies, then:
ansible-playbook -i ansible/inventory.ini ansible/install_monitoring.yml # monitoring tools in both containers
```

| File | Purpose |
| --- | --- |
| `ansible/inventory.ini` | `[ec2]` host (local by default, SSH variant commented) and `[containers]` reached through Docker |
| `ansible/deploy_ec2.yml` | Installs Docker Engine + Compose plugin, adds swap, writes `.env`, `docker compose up --build`, checks `/api/health` |
| `ansible/install_monitoring.yml` | Installs and verifies `procps` (`procps-ng` on Alpine), `htop`, `curl` in each container; checks each service answers; idempotent (second run `changed=0`, enforced in CI) |

Security group: allow **22** (your IP) and **80** (anyone). The app is then at `http://<EC2 public IP or DNS>/`.

---

## Paper (LaTeX)

`paper/main.tex` is the manuscript in Elsevier's `elsarticle` format (preprint layout; target journal *Computers & Security*), with `paper/references.bib`. It includes a **Reproducibility and DevOps** section describing this pipeline. Every number comes from `results/`.

- **Overleaf:** New Project → Upload Project → zip of `paper/`; compiler pdfLaTeX. Download the PDF and commit it as `paper/main.pdf`.
- **Locally:** `cd paper && latexmk -pdf main.tex`

Before submission, fill in the corresponding-author e-mail, the repository URL and the generative-AI declaration.

---

## Roadmap

- [x] Reproduce the paper's clean results and subdomain collapse
- [x] Audit benign-class structure and build the rule baseline
- [x] Template-neutral evaluation and hard-phishing subset
- [x] Per-class attack analysis (Logistic Regression)
- [x] Package the model as a Flask API with an Angular interface, CI and GitHub Pages
- [x] Bootstrap confidence intervals, McNemar tests and multiple seeds
- [x] Registered-domain (eTLD+1) disjoint split check
- [x] Template-mimicry attack and single-feature leakage audit
- [x] Experiments as scripts with JSON results, shared attack code, CI reproduction check
- [x] Web app: both models, attack playground, research results tab
- [ ] Per-class analysis for XGBoost (`--models lr xgb`) and BERT (`06_bert.py`, GPU): scripts ready
- [ ] Debiased benign URL set with realistic paths and subdomains (`collect_external.py`: script ready)
- [ ] Re-run all six attack families on the debiased set (`05_external.py`: script ready)
- [x] PHP REST API with PHP-vs-Python parity tests
- [x] Decoupled CI (backend, frontend, research) and an end-to-end Docker + Ansible quality gate
- [x] AWS EC2 deployment and container monitoring with Ansible
- [x] Paper draft in LaTeX (`paper/`)
- [ ] Preprint and journal submission

---

## Limitations

**Research**
- The host-only input discards path information, so its results are a lower bound, not the best achievable accuracy.
- The hard-phishing subset is small (n = 145).
- For TLD-swap, typo and homoglyph attacks, a "benign" label on a modified safe URL is not well defined; we read those results as acceptance of lookalike domains.
- Attack operators are our own implementation of the paper's description.
- Statistical results cover Logistic Regression; XGBoost and BERT runs use the same scripts and are pending.

**Web application**
- The demo is a **research and teaching prototype, not a security tool**. The deployed model inherits the template bias described above: it misses about 70% of phishing URLs that look like a bare `https://www.` homepage. Do not use it to make real security decisions.
- The EC2 deployment serves plain HTTP on port 80. Add a domain and TLS (for example a reverse proxy with Let's Encrypt) before sharing it widely.
- Monitoring packages installed by Ansible live in the containers' writable layer; re-run `install_monitoring.yml` after the containers are recreated.
- The GitHub Pages site is static and cannot make predictions.

---

## Acknowledgements

The benign-template pattern in PhiUSIIL was first noted in independent public code audits, including
[phish-drift](https://github.com/awesomedudeworld13/phish-drift),
[phishing-url-detection](https://github.com/ollivianguy/phishing-url-detection),
[phishguard](https://github.com/yuvraj1624/phishguard) and
[phishing-url-classifier](https://github.com/Panshul-mishra/phishing-url-classifier).
Our work independently verifies and quantifies it and examines its effect on published robustness results.

We thank the authors of the original paper and of the PhiUSIIL dataset for making their work publicly available.

---

## Citation

If you use this work, please cite the original paper and dataset:

```bibtex
@article{ahamed2026integrated,
  title   = {An integrated evaluation protocol for adversarial robustness, generalization, and explanation stability in URL-based phishing detection},
  author  = {Ahamed, Tanvir and Kakon, Shawon Chakrabarty and Al Farid, Fahmid and Uddin, Jia and Abdul Karim, Hezerul Bin},
  journal = {Frontiers in Computer Science},
  volume  = {8},
  pages   = {1834407},
  year    = {2026},
  doi     = {10.3389/fcomp.2026.1834407}
}

@article{prasad2024phiusiil,
  title   = {PhiUSIIL: A diverse security profile empowered phishing URL detection framework based on similarity index and incremental learning},
  author  = {Prasad, Arvind and Chandra, Shalini},
  journal = {Computers \& Security},
  pages   = {103545},
  year    = {2024},
  doi     = {10.1016/j.cose.2023.103545}
}
```

A citation for this project will be added once the paper is available.

---

## Authors

- Mutwassim Haider — Air University Islamabad / Creative Technologies
- Supervisor: Sir Ali Javid Peerzada