"""Tests for the shared attack operators (the /attack endpoint is tested in backend/tests)."""
import random
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "ml"))
from attacks import (DEPTHS, FAMILIES, IDENTITY, host_only,  # noqa: E402
                     mutate_url, template_mimic)

PHISH = "http://login-apple.com/verify"
SAFE = "https://www.southbankmosaics.com"


def test_operators_are_deterministic_for_a_seed():
    for fam in FAMILIES + ("padding", "path"):
        for d in DEPTHS:
            a = mutate_url(SAFE, fam, d, random.Random(7))
            b = mutate_url(SAFE, fam, d, random.Random(7))
            assert a == b


def test_subdomain_keeps_registered_domain():
    out = mutate_url(SAFE, "subdomain", 2, random.Random(1337))
    assert out.endswith(".www.southbankmosaics.com")
    assert out.count(".") == SAFE.count(".") + 2


def test_template_mimic_produces_benign_template():
    assert template_mimic(PHISH) == "https://www.login-apple.com"
    assert template_mimic(SAFE) == SAFE


def test_host_only_removes_every_www_label():
    assert host_only("https://www.a.www.example.com/x?y=1") == "a.example.com"


def test_identity_labels_cover_all_families():
    for fam in FAMILIES + ("template", "padding", "path"):
        assert IDENTITY[fam] in ("preserving", "altering")
