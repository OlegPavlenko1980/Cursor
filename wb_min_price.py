"""
Поиск товаров с минимальной ценой на Wildberries через публичный API поиска.

Использует внутренний API, который вызывает сам сайт WB при поиске товаров.
Реализованы меры защиты от блокировки: ротация User-Agent, случайные задержки,
повторные попытки с экспоненциальной задержкой, несколько резервных хостов,
поддержка прокси.
"""

import argparse
import json
import random
import sys
import time
from dataclasses import dataclass
from typing import Optional

import requests

SEARCH_HOSTS = [
    "https://search.wb.ru/exactmatch/ru/common/v9/search",
    "https://search.wb.ru/exactmatch/ru/common/v13/search",
]

USER_AGENTS = [
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
    "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0",
    "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Safari/605.1.15",
    "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0",
]


@dataclass
class Product:
    product_id: int
    name: str
    brand: str
    price: float
    sale_price: float
    rating: float
    feedbacks: int
    url: str


def _random_headers() -> dict:
    """Генерирует набор заголовков, имитирующих обычный браузер."""
    return {
        "User-Agent": random.choice(USER_AGENTS),
        "Accept": "application/json, text/plain, */*",
        "Accept-Language": "ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7",
        "Accept-Encoding": "gzip, deflate, br",
        "Origin": "https://www.wildberries.ru",
        "Referer": "https://www.wildberries.ru/",
        "Connection": "keep-alive",
        "Sec-Fetch-Dest": "empty",
        "Sec-Fetch-Mode": "cors",
        "Sec-Fetch-Site": "cross-site",
    }


def _random_delay(min_sec: float = 2.0, max_sec: float = 5.0) -> None:
    """Случайная пауза, чтобы не нагружать сервер монотонно."""
    delay = random.uniform(min_sec, max_sec)
    time.sleep(delay)


def _fetch_page(
    params: dict,
    *,
    proxy: Optional[str] = None,
    max_retries: int = 3,
) -> Optional[dict]:
    """
    Загружает одну страницу результатов с автоматическими повторами
    и перебором резервных хостов.
    """
    session = requests.Session()
    if proxy:
        session.proxies.update({"http": proxy, "https": proxy})

    last_error = None
    for attempt in range(1, max_retries + 1):
        url = random.choice(SEARCH_HOSTS)
        headers = _random_headers()

        try:
            resp = session.get(url, params=params, headers=headers, timeout=15)

            if resp.status_code == 200:
                try:
                    return resp.json()
                except ValueError:
                    last_error = "Ответ не является JSON"
                    continue

            if resp.status_code == 429:
                wait = 5.0 * (2 ** (attempt - 1)) + random.uniform(1, 3)
                print(
                    f"  [!] Код 429 (слишком много запросов). "
                    f"Ждём {wait:.0f} сек перед попыткой {attempt + 1}/{max_retries}…",
                    file=sys.stderr,
                )
                time.sleep(wait)
                continue

            last_error = f"HTTP {resp.status_code}"

        except requests.RequestException as exc:
            last_error = str(exc)

        if attempt < max_retries:
            backoff = 3.0 * attempt + random.uniform(0, 2)
            time.sleep(backoff)

    print(f"  [!] Не удалось загрузить страницу после {max_retries} попыток: {last_error}", file=sys.stderr)
    return None


def search_products(
    query: str,
    *,
    pages: int = 1,
    sort: str = "priceup",
    proxy: Optional[str] = None,
) -> list[Product]:
    """
    Ищет товары по запросу через публичный API Wildberries.

    Args:
        query: Поисковый запрос (например, «кроссовки Nike»).
        pages: Сколько страниц результатов загрузить (по 100 товаров на странице).
        sort: Сортировка — ``priceup`` (по возрастанию цены), ``pricedown``,
              ``popular``, ``rate``, ``newly``.
        proxy: Адрес прокси (``http://user:pass@host:port``), необязательно.

    Returns:
        Список объектов :class:`Product`, отсортированный по sale_price.
    """
    products: list[Product] = []

    for page in range(1, pages + 1):
        params = {
            "ab_testing": "false",
            "appType": "1",
            "curr": "rub",
            "dest": "-1257786",
            "page": page,
            "query": query,
            "resultset": "catalog",
            "sort": sort,
            "spp": "30",
            "suppressSpellcheck": "false",
        }

        print(f"  Загрузка страницы {page}/{pages}…")
        data = _fetch_page(params, proxy=proxy)

        if data is None:
            break

        raw_products = data.get("data", {}).get("products", [])
        if not raw_products:
            print(f"  Страница {page}: товары не найдены, завершаем.")
            break

        for item in raw_products:
            price_raw = item.get("priceU", 0)
            sale_raw = item.get("salePriceU", price_raw)
            pid = item.get("id", 0)

            products.append(
                Product(
                    product_id=pid,
                    name=item.get("name", "—"),
                    brand=item.get("brand", "—"),
                    price=price_raw / 100,
                    sale_price=sale_raw / 100,
                    rating=item.get("reviewRating", 0),
                    feedbacks=item.get("feedbacks", 0),
                    url=f"https://www.wildberries.ru/catalog/{pid}/detail.aspx",
                )
            )

        print(f"  Страница {page}: загружено {len(raw_products)} товаров.")

        if page < pages:
            _random_delay()

    products.sort(key=lambda p: p.sale_price)
    return products


def print_results(products: list[Product], top_n: int = 20) -> None:
    """Красиво выводит топ-N товаров с минимальной ценой."""
    if not products:
        print("\nТовары не найдены.")
        print("Возможные причины:")
        print("  - IP заблокирован Wildberries (используйте --proxy)")
        print("  - Запрос не дал результатов (попробуйте другие ключевые слова)")
        return

    shown = min(top_n, len(products))
    print(f"\n{'='*90}")
    print(f"  Найдено товаров: {len(products)}  |  Показаны {shown} с минимальной ценой")
    print(f"{'='*90}\n")

    for i, p in enumerate(products[:top_n], start=1):
        discount = 0
        if p.price > 0:
            discount = round((1 - p.sale_price / p.price) * 100)
        print(f"  {i:>3}. {p.name}")
        print(f"       Бренд: {p.brand}")
        print(f"       Цена:  {p.sale_price:,.0f} ₽  (было {p.price:,.0f} ₽, скидка {discount}%)")
        print(f"       Рейтинг: {p.rating}  |  Отзывов: {p.feedbacks}")
        print(f"       Ссылка:  {p.url}")
        print()


def save_json(products: list[Product], path: str) -> None:
    """Сохраняет результаты в JSON-файл."""
    data = [
        {
            "id": p.product_id,
            "name": p.name,
            "brand": p.brand,
            "price": p.price,
            "sale_price": p.sale_price,
            "rating": p.rating,
            "feedbacks": p.feedbacks,
            "url": p.url,
        }
        for p in products
    ]
    with open(path, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=2)
    print(f"Результаты сохранены в {path}")


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Поиск товаров с минимальной ценой на Wildberries",
    )
    parser.add_argument("query", help="Поисковый запрос (например, «кроссовки Nike»)")
    parser.add_argument(
        "-p", "--pages", type=int, default=3,
        help="Количество страниц для загрузки (по ~100 товаров, по умолчанию 3)",
    )
    parser.add_argument(
        "-n", "--top", type=int, default=20,
        help="Сколько самых дешёвых товаров показать (по умолчанию 20)",
    )
    parser.add_argument(
        "-s", "--sort", default="priceup",
        choices=["priceup", "pricedown", "popular", "rate", "newly"],
        help="Сортировка результатов на стороне WB (по умолчанию priceup)",
    )
    parser.add_argument(
        "--proxy",
        help="HTTP/SOCKS прокси (например http://user:pass@host:port)",
    )
    parser.add_argument(
        "-o", "--output",
        help="Путь для сохранения результатов в JSON",
    )
    args = parser.parse_args()

    print(f"\nИщем «{args.query}» на Wildberries (страниц: {args.pages})…\n")

    products = search_products(
        args.query,
        pages=args.pages,
        sort=args.sort,
        proxy=args.proxy,
    )

    print_results(products, top_n=args.top)

    if args.output:
        save_json(products, args.output)


if __name__ == "__main__":
    main()
