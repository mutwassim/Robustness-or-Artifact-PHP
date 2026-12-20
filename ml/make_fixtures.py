"""Generate backend/tests/fixtures/parity.json from the Python reference code.

The PHP API re-implements URL normalisation, the TF-IDF + LR models and the
seeded attack operators. This script records what the Python originals return
for a fixed set of URLs, and backend/tests/ParityTest.php checks that PHP
returns the same. Re-run it whenever the models or ml/attacks.py change:

    python ml/make_fixtures.py
"""
import json
import random
import sys
from pathlib import Path

import joblib
import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "ml"))
from attacks import DEPTHS, FAMILIES, PATH_FAMILIES, host_only, mutate_url  # noqa: E402
from url_utils import normalize_url  # noqa: E402

URLS = [
    "https://www.southbankmosaics.com",
    "http://login-apple.com/verify",
    "https://www.login-apple.com",
    "https://www.google.com/",
    "  HTTPS://WWW.Example.COM/Path?Q=1#Frag  ",
    "paypal.com.secure-login.verify-account.xyz/signin?user=a",
    "http://user:pass@Example.com:8080/a/b",
    "http://example.com:0/x",
    "http://example.com:99999/x",
    "www.bücher.de/katalog",
    "https://xn--pple-43d.com/login",
    "http://192.168.0.1/admin/login.php",
    "http://[2001:db8::1]:8443/path",
    "https://ｅｘａｍｐｌｅ．ｃｏｍ／ｌｏｇｉｎ",
    "http://exa\tmple.com/a\nb",
    "ftp://files.example.org/pub/file.zip",
    "https://secure.bankofamerica.com.account-update.info/",
    "https://www.amazon.co.uk/gp/your-account",
    "http://bit.ly/3xYz12",
    "https://docs.google.com/forms/d/e/1FAIpQLSf/viewform",
    "https://www.a.www.example.com/x?y=1",
    "mailto:someone@example.com",
    "http://example..com/",
    "https://www.ebay.com/itm/123456789?hash=item1c%20space",
    "https://münchen.de/straße",
    "http://xn--80ak6aa92e.com",
    "https://www.wikipedia.org/wiki/Phishing  extra   spaces",
    "a",
]
ATTACK_URLS = [
    "https://www.southbankmosaics.com",
    "http://login-apple.com/verify",
    "https://secure.paypal-account-update.com/login?x=1",
    "example.org/path",
    "http://www.applesupport-microsoftverification.co.uk/a#b",
]
SEEDS = [1337, 7, 0, 2**40 + 5]


def main():
    models = {}
    for key, name in (("original", "model_bundle.joblib"), ("host_only", "host_only_bundle.joblib")):
        models[key] = joblib.load(ROOT / "ml" / "models" / name)["pipeline"]

    predictions = []
    for url in URLS:
        row = {"URL": url, "normalized": normalize_url(url)}
        try:
            row["host_view"] = host_only(row["normalized"])
        except ValueError:
            row["host_view"] = None
        for key, pipe in models.items():
            try:
                row[key] = float(pipe.predict_proba(pd.DataFrame([[url]], columns=["URL"]))[0][1])
            except ValueError:
                row[key] = None  # the API answers 400 for these
        predictions.append(row)

    attacks = []
    for url in ATTACK_URLS:
        for fam in FAMILIES + PATH_FAMILIES + ("template",):
            for depth in DEPTHS if fam != "template" else (1,):
                for seed in SEEDS:
                    attacks.append({"URL": url, "family": fam, "depth": depth, "seed": seed,
                                    "mutated": mutate_url(url, fam, depth, random.Random(seed))})

    rng = random.Random(1337)
    pop = list(range(100))
    streams = {"seed": 1337, "randrange_1000": [rng.randrange(1000) for _ in range(5)],
               "sample_8_3": rng.sample(list(range(8)), 3), "sample_100_30": rng.sample(pop, 30),
               "choice": rng.choice(["swap", "drop", "dup"])}

    out = ROOT / "backend" / "tests" / "fixtures" / "parity.json"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps({"predictions": predictions,
                               "attacks": attacks, "random": streams},
                              ensure_ascii=False, indent=1), encoding="utf-8")
    print(f"Wrote {out}: {len(predictions)} predictions, {len(attacks)} attack mutations")


if __name__ == "__main__":
    main()
