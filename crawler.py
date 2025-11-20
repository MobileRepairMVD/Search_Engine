import os
import requests
import fitz  # pymupdf
import docx
import pptx
from striprtf.striprtf import rtf_to_text
from odf.opendocument import load
from odf.text import P
from bs4 import BeautifulSoup
from urllib.parse import urljoin, urlparse
import mysql.connector
import datetime
import time
import collections
import threading
import urllib.robotparser
from langdetect import detect, LangDetectException

# --- Configuración ---
MAX_WORKERS = 5
CRAWL_DELAY_DEFAULT = 1.0
MAX_QUEUE_SIZE = 100000
USER_AGENT = "Mozilla/5.0 (compatible; MyCrawlerBot/1.0; +https://mobilerepair.com.uy/bot)"

visited = set()
queue = collections.deque()
robots_parsers = {}
last_access_time = {}


def connect_db():
    return mysql.connector.connect(
        host="localhost",
        user="crawler",
        password="tu_password_segura",
        database="search_engine"
    )


def save_page(url, title, description, content, page_type='web', images=None, videos=None):
    db = connect_db()
    cursor = db.cursor()
    cursor.execute("""
        INSERT IGNORE INTO pages (url, title, description, content, last_indexed, type)
        VALUES (%s, %s, %s, %s, %s, %s)
    """, (url, title, description, content, datetime.datetime.now(), page_type))
    db.commit()

    if images:
        for img in images:
            cursor.execute("""
                INSERT IGNORE INTO images (page_url, image_url) VALUES (%s, %s)
            """, (url, img))
    if videos:
        for vid in videos:
            cursor.execute("""
                INSERT IGNORE INTO videos (page_url, video_url) VALUES (%s, %s)
            """, (url, vid))

    db.commit()
    db.close()


def save_image(page_url, image_url, alt_text=""):
    db = connect_db()
    cursor = db.cursor()
    cursor.execute("""
        INSERT IGNORE INTO images (page_url, image_url, alt_text)
        VALUES (%s, %s, %s)
    """, (page_url, image_url, alt_text))
    db.commit()
    db.close()


def can_fetch(url):
    parsed = urlparse(url)
    base = f"{parsed.scheme}://{parsed.netloc}"
    if base not in robots_parsers:
        rp = urllib.robotparser.RobotFileParser()
        rp.set_url(urljoin(base, "/robots.txt"))
        try:
            rp.read()
        except:
            rp = None
        robots_parsers[base] = rp
    rp = robots_parsers.get(base)
    if rp:
        return rp.can_fetch(USER_AGENT, url)
    return True


def wait_for_crawl_delay(url):
    parsed = urlparse(url)
    domain = parsed.netloc
    now = time.time()
    delay = CRAWL_DELAY_DEFAULT
    rp = robots_parsers.get(f"{parsed.scheme}://{domain}")
    if rp:
        try:
            delay = rp.crawl_delay(USER_AGENT) or delay
        except:
            pass
    last_time = last_access_time.get(domain, 0)
    wait_time = delay - (now - last_time)
    if wait_time > 0:
        time.sleep(wait_time)
    last_access_time[domain] = time.time()


def download_file(url, filename):
    headers = {"User-Agent": USER_AGENT}
    r = requests.get(url, timeout=15, headers=headers)
    r.raise_for_status()
    with open(filename, "wb") as f:
        f.write(r.content)
    return filename


def extract_text_pdf(path):
    text = ""
    try:
        doc = fitz.open(path)
        for page in doc:
            text += page.get_text()
        doc.close()
    except Exception as e:
        print(f"Error leyendo PDF: {e}")
    return text


def extract_text_docx(path):
    text = ""
    try:
        doc = docx.Document(path)
        for para in doc.paragraphs:
            text += para.text + "\n"
    except Exception as e:
        print(f"Error leyendo DOCX: {e}")
    return text


def extract_text_pptx(path):
    text = ""
    try:
        prs = pptx.Presentation(path)
        for slide in prs.slides:
            for shape in slide.shapes:
                if hasattr(shape, "text"):
                    text += shape.text + "\n"
    except Exception as e:
        print(f"Error leyendo PPTX: {e}")
    return text


def extract_text_rtf(path):
    text = ""
    try:
        with open(path, "r", encoding='utf-8', errors='ignore') as f:
            content = f.read()
        text = rtf_to_text(content)
    except Exception as e:
        print(f"Error leyendo RTF: {e}")
    return text


def extract_text_odt(path):
    text = ""
    try:
        doc = load(path)
        allparas = doc.getElementsByType(P)
        for para in allparas:
            text += "".join([node.data for node in para.childNodes if node.nodeType == node.TEXT_NODE]) + "\n"
    except Exception as e:
        print(f"Error leyendo ODT: {e}")
    return text


def extract_text_txt(path):
    text = ""
    try:
        with open(path, "r", encoding='utf-8', errors='ignore') as f:
            text = f.read()
    except Exception as e:
        print(f"Error leyendo TXT: {e}")
    return text


def extract_text_generic(url, ext):
    temp_filename = "tempfile" + ext
    try:
        download_file(url, temp_filename)
        if ext == ".pdf":
            return extract_text_pdf(temp_filename)
        elif ext == ".docx":
            return extract_text_docx(temp_filename)
        elif ext == ".pptx":
            return extract_text_pptx(temp_filename)
        elif ext == ".rtf":
            return extract_text_rtf(temp_filename)
        elif ext == ".odt":
            return extract_text_odt(temp_filename)
        elif ext == ".txt":
            return extract_text_txt(temp_filename)
        else:
            return ""
    finally:
        if os.path.exists(temp_filename):
            os.remove(temp_filename)


def extract_images_videos(soup, base_url):
    images = []
    videos = []
    for img in soup.find_all("img", src=True):
        src = urljoin(base_url, img["src"])
        images.append(src)
    for video in soup.find_all("video"):
        sources = video.find_all("source")
        for source in sources:
            if source.has_attr("src"):
                videos.append(urljoin(base_url, source["src"]))
        if video.has_attr("src"):
            videos.append(urljoin(base_url, video["src"]))
    return images, videos


def worker():
    while True:
        try:
            url = None
            try:
                url = queue.popleft()
            except IndexError:
                break  # cola vacía

            if url in visited:
                continue
            if not can_fetch(url):
                print(f"Bloqueado por robots.txt: {url}")
                continue

            wait_for_crawl_delay(url)
            print(f"Crawling: {url}")

            headers = {"User-Agent": USER_AGENT}
            success = False

            # 🔹 Nuevo: intentar hasta 5 veces antes de rendirse
            for attempt in range(5):
                try:
                    res = requests.get(url, timeout=15, headers=headers)
                    success = True
                    break
                except Exception as e:
                    print(f"❌ Error en {url} (intento {attempt+1}/5): {e}")
                    time.sleep(1)

            if not success:
                print(f"⚠️ Saltando {url} tras 5 intentos fallidos.")
                continue

            visited.add(url)
            content_type = res.headers.get('Content-Type', '').lower()
            parsed_url = urlparse(url)
            ext = os.path.splitext(parsed_url.path)[1].lower()

            if ext in ['.pdf', '.docx', '.pptx', '.rtf', '.odt', '.txt']:
                text = extract_text_generic(url, ext)
                if text.strip():
                    save_page(url, title=f'Documento {ext}', description='', content=text, page_type='doc')
                continue

            if 'application/pdf' in content_type:
                text = extract_text_generic(url, '.pdf')
                if text.strip():
                    save_page(url, title='PDF Document', description='', content=text, page_type='pdf')
                continue

            if 'text/html' in content_type:
                soup = BeautifulSoup(res.text, "html.parser")
                title = soup.title.string.strip() if soup.title else ""
                description_tag = soup.find("meta", attrs={"name": "description"})
                description = description_tag["content"].strip() if description_tag else ""
                images, videos = extract_images_videos(soup, url)
                save_page(url, title, description, soup.get_text(), page_type='web', images=images, videos=videos)

                links = set()
                for a in soup.find_all("a", href=True):
                    href = a['href']
                    full_url = urljoin(url, href)
                    if urlparse(full_url).scheme in ["http", "https"]:
                        links.add(full_url)

                try:
                    lang = detect(res.text)
                except LangDetectException:
                    lang = None

                spanish_links = []
                other_links = []
                for link in links:
                    if link not in visited and len(visited) < MAX_QUEUE_SIZE:
                        domain = urlparse(link).netloc.lower()
                        if lang == 'es' or domain.endswith(('.es', '.mx', '.ar', '.uy', '.cl', '.pe', '.co', '.ve')):
                            spanish_links.append(link)
                        else:
                            other_links.append(link)

                for l in spanish_links:
                    queue.appendleft(l)
                for l in other_links:
                    queue.append(l)

        except Exception as e:
            print(f"? Error en {url}: {e}")

        time.sleep(0.5)


def main():
    seeds = [
        "https://www.mobilerepair.com.uy",
        "https://www.wikipedia.org",
        "https://www.bbc.com",
        "https://www.cnn.com",
        "https://www.elpais.com",
        "https://www.nytimes.com",
        "https://www.google.com",
        "https://www.yahoo.com",
        "https://www.youtube.com",
        "https://www.vimeo.com",
    ]
    for seed in seeds:
        queue.append(seed)

    threads = []
    for _ in range(MAX_WORKERS):
        t = threading.Thread(target=worker)
        t.start()
        threads.append(t)

    for t in threads:
        t.join()

    print("Crawling terminado.")


if __name__ == "__main__":
    main()
