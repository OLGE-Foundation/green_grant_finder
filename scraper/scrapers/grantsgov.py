"""Grants.gov scraper.

Grants.gov exposes a free, key-less JSON search API (`/v1/api/search2`), so unlike
the UNEP/Climateworks scrapers this reads structured data instead of parsing HTML.
We query it one "funding category" at a time — the API doesn't tell us which
category a result matched, and querying per-category lets us tag the sector
reliably. Everything returned is U.S. federal funding, so region is North America.
"""

import html
import logging
from datetime import datetime

import httpx

from scrapers._helpers import grant_row

logger = logging.getLogger(__name__)

API_URL = "https://api.grants.gov/v1/api/search2"
DETAIL_URL = "https://www.grants.gov/search-results-detail/{opp_id}"
PAGE_SIZE = 100

# Grants.gov funding-category codes we treat as "green", each mapped to the
# closest sector in our directory.
CATEGORY_SECTORS: list[tuple[str, str]] = [
    ("EN", "Clean energy"),             # Energy
    ("AG", "Sustainable agriculture"),  # Agriculture
    ("NR", "Biodiversity"),             # Natural Resources
    ("ENV", "Climate adaptation"),      # Environment
]


def _iso_from_us_date(value: str | None) -> str | None:
    """Grants.gov returns MM/DD/YYYY. Convert to ISO (YYYY-MM-DD), else None.

    We convert here rather than via the shared parse_deadline() because that
    helper treats ambiguous numeric dates as day-first (international), which
    would flip Grants.gov's US month-first dates.
    """
    if not value or not value.strip():
        return None
    try:
        return datetime.strptime(value.strip(), "%m/%d/%Y").strftime("%Y-%m-%d")
    except ValueError:
        return None


def _row_from_hit(hit: dict, sector: str) -> dict | None:
    # Grants.gov embeds HTML entities (e.g. &ndash;, &amp;) in text fields.
    title = html.unescape((hit.get("title") or "").strip())
    opp_id = str(hit.get("id") or "").strip()
    if not title or not opp_id:
        return None

    agency = html.unescape((hit.get("agency") or "").strip()) or "U.S. Federal Government"
    number = (hit.get("number") or "").strip()
    # search2 returns no synopsis text, so compose a description from the fields
    # we do have — enough for a useful listing and for tag inference.
    description = (
        f"{title}. Federal funding opportunity"
        + (f" {number}" if number else "")
        + f" from {agency}, listed on Grants.gov."
    )

    return grant_row(
        title=title,
        provider=agency,
        description=description,
        url=DETAIL_URL.format(opp_id=opp_id),
        deadline=_iso_from_us_date(hit.get("closeDate")),
        sector=[sector],
        region=["North America"],  # Grants.gov lists U.S. federal grants
    )


def _fetch_category(client: httpx.Client, code: str) -> list[dict]:
    hits: list[dict] = []
    start = 0
    while True:
        response = client.post(
            API_URL,
            json={
                "oppStatuses": "posted",
                "fundingCategories": code,
                "rows": PAGE_SIZE,
                "startRecordNum": start,
            },
        )
        response.raise_for_status()
        data = response.json().get("data", {})
        page = data.get("oppHits") or []
        hits.extend(page)
        hit_count = int(data.get("hitCount") or 0)
        start += PAGE_SIZE
        if not page or start >= hit_count:
            break
    return hits


def scrape() -> list[dict]:
    grants: list[dict] = []
    seen_urls: set[str] = set()

    with httpx.Client(timeout=30.0, follow_redirects=True) as client:
        for code, sector in CATEGORY_SECTORS:
            try:
                hits = _fetch_category(client, code)
            except httpx.HTTPError as exc:
                logger.error("Grants.gov category %s request failed: %s", code, exc)
                continue
            except ValueError as exc:
                logger.error("Grants.gov category %s parse failed: %s", code, exc)
                continue

            added = 0
            for hit in hits:
                row = _row_from_hit(hit, sector)
                if row and row["url"] not in seen_urls:
                    seen_urls.add(row["url"])
                    grants.append(row)
                    added += 1
            logger.info("Grants.gov category %s returned %d new grants", code, added)

    logger.info("Grants.gov scraper extracted %d grants total", len(grants))
    return grants
