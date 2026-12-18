"""Tiện ích xử lý ngôn ngữ tiếng Việt gọn nhẹ cho tìm kiếm ảnh lai (Hybrid Retrieval).

Bao gồm:
- Chuẩn hóa dấu tiếng Việt (hỗ trợ đ/Đ) và phân biệt truy vấn có dấu / không dấu.
- Tách từ có thứ tự, sinh cụm 2 từ liền kề (Bigram) giữ đúng nghĩa từ ghép tiếng Việt
  (vd: "bảng trắng", "cà phê", "xe đạp", "phố cổ").
- Danh sách hư từ (Vietnamese Stopwords) giảm trọng số các từ nối chung chung.
- Từ điển đồng nghĩa tiếng Việt (Việt-Việt & Việt-Anh, hỗ trợ cụm 1..4 từ).
- Khớp mờ sai chính tả nhẹ (Damerau-Levenshtein <= 1 cho từ dài >= 5 ký tự) được tiền xử lý
  đúng 1 lần cho mỗi truy vấn (PreparedQuery) -> tốc độ < 3ms trên 510+ ảnh.
"""

from __future__ import annotations

from dataclasses import dataclass
import math
import re
import unicodedata

_WORD_RE = re.compile(r"[^\W_]+", flags=re.UNICODE)


def strip_accents_vi(text: str) -> str:
    """Chuyển chuỗi tiếng Việt có dấu sang không dấu (hỗ trợ cả chữ đ/Đ)."""
    s = text.lower().replace("đ", "d")
    decomposed = unicodedata.normalize("NFD", s)
    return "".join(ch for ch in decomposed if unicodedata.category(ch) != "Mn")


def has_vietnamese_accents(text: str) -> bool:
    """Kiểm tra chuỗi có chứa dấu tiếng Việt hoặc chữ đ/Đ hay không."""
    return text.lower() != strip_accents_vi(text)


# Hư từ tiếng Việt có mật độ cao nhưng ít giá trị phân biệt hình ảnh (trọng số thấp 0.20).
VI_STOPWORDS: frozenset[str] = frozenset(
    {
        "một", "hai", "các", "những", "của", "và", "với", "tại", "ở",
        "trong", "trên", "dưới", "bên", "cạnh", "gần", "đang", "được",
        "là", "có", "cho", "từ", "về", "đến", "vào", "ra", "rất", "khá",
        "này", "kia", "đó", "đây", "hay", "hoặc", "như", "cùng", "kèm",
        "ảnh", "hình", "bức", "tấm", "chụp", "cảnh", "góc", "màu",
    }
)
VI_STOPWORDS_ASCII: frozenset[str] = frozenset(strip_accents_vi(w) for w in VI_STOPWORDS)


# Nhóm từ đồng nghĩa THẬT (2 chiều) phủ các chủ đề kho ảnh — tuyệt đối không gộp các khái niệm khác loại
# (vd: không gộp "phở bò" với "phở gà", không gộp "đèn bàn" với "đèn đường", không gộp "phố cổ" với "đèn lồng").
VI_SYNONYM_GROUPS: tuple[tuple[str, ...], ...] = (
    # Công nghệ, lớp học, thư viện
    ("laptop", "máy tính xách tay", "macbook", "notebook"),
    ("máy tính", "máy vi tính", "pc", "desktop", "màn hình máy tính"),
    ("bảng trắng", "whiteboard", "bảng viết bút lông"),
    ("phòng máy", "phòng máy tính", "phòng lab", "phòng thực hành máy tính"),
    ("lớp học", "phòng học", "giảng đường"),
    ("thư viện", "phòng đọc"),
    ("giá sách", "kệ sách", "tủ sách"),
    ("sách", "cuốn sách", "quyển sách"),
    ("bút", "cây bút"),
    ("sổ tay", "cuốn sổ", "quyển vở", "tập vở"),
    ("điện thoại", "smartphone", "điện thoại di động"),
    ("máy ảnh", "camera"),
    # Giao thông & Đô thị
    ("ô tô", "xe hơi", "xe ô tô", "xe con", "oto"),
    ("xe máy", "xe gắn máy", "mô tô", "xe tay ga", "moto"),
    ("xe đạp", "bicycle"),
    ("xe buýt", "xe bus", "bus"),
    ("tàu hỏa", "xe lửa", "tàu lửa"),
    ("máy bay", "phi cơ", "tàu bay"),
    ("thuyền", "con thuyền", "ghe", "xuồng", "đò"),
    ("đường phố", "con phố", "phố phường", "đại lộ"),
    ("tòa nhà", "cao ốc", "nhà cao tầng", "chung cư"),
    ("cầu", "cây cầu"),
    # Ẩm thực Việt Nam & Đồ uống
    ("cà phê", "cafe", "coffee"),
    ("cốc cà phê", "ly cà phê", "tách cà phê"),
    ("cốc", "ly", "tách"),
    ("bát", "tô"),
    ("bát phở", "tô phở"),
    ("bát bún", "tô bún"),
    ("bánh mì", "bánh mỳ", "ổ bánh mì"),
    ("đĩa cơm", "bát cơm", "suất cơm"),
    ("tách trà", "ly trà", "chén trà"),
    ("ẩm thực", "món ăn", "đồ ăn", "thức ăn"),
    ("nhà ăn", "căng tin", "căn tin", "quán ăn", "nhà hàng"),
    # Động vật & Thiên nhiên
    ("chó", "cún", "chú chó", "con chó"),
    ("mèo", "chú mèo", "con mèo"),
    ("chim", "chú chim", "con chim"),
    ("cá", "đàn cá"),
    ("bướm", "con bướm"),
    ("biển", "bãi biển", "bờ biển", "đại dương"),
    ("núi", "đồi núi", "dãy núi", "rừng núi"),
    ("hồ", "mặt hồ", "hồ nước"),
    ("sông", "dòng sông", "bờ sông"),
    ("hoa", "bông hoa", "đóa hoa"),
    ("cây", "cây xanh", "hàng cây"),
    ("hoàng hôn", "chiều tà", "mặt trời lặn"),
    ("bình minh", "mặt trời mọc", "sáng sớm"),
    # Kiến trúc, khuôn viên & Đời sống
    ("chùa", "ngôi chùa", "đền chùa"),
    ("khuôn viên", "sân trường", "campus"),
    ("hội trường", "khán phòng"),
    ("ghế", "ghế ngồi"),
    ("sofa", "ghế sofa", "ghế sô pha"),
    ("bàn học", "bàn làm việc"),
    ("đèn bàn", "đèn học"),
    ("cửa sổ", "khung cửa sổ"),
)


_CONJ_ACCENTED_RE = re.compile(r"\s+(?:có|với|và|kèm|cùng)\s+", flags=re.IGNORECASE)
# Với câu không dấu, tránh cắt nhầm các cụm danh từ ghép phổ biến như
# "pho co", "nha co", "lang co", "do co", "banh kem", "co gai", "co giao", "co dien", "cung dien".
_CONJ_UNACCENTED_RE = re.compile(
    r"(?:"
    r"(?<!\bpho)(?<!\bnha)(?<!\blang)(?<!\bdo)\s+\bco\b(?!\s+(?:gai|giao|dien|kinh)\b)\s+"
    r"|\s+\b(?:voi|va)\b\s+"
    r"|(?<!\bbanh)\s+\bkem\b\s+"
    r"|\s+\bcung\b(?!\s+dien\b)\s+"
    r")",
    flags=re.IGNORECASE,
)
_NEG_ACCENTED_RE = re.compile(r"\s+(?:không\s+có|chưa\s+có|không\s+chứa)\s+", flags=re.IGNORECASE)
_NEG_UNACCENTED_RE = re.compile(r"\s+(?:khong\s+co|chua\s+co|khong\s+chua)\s+", flags=re.IGNORECASE)
_NEG_SUB_ACCENTED_RE = re.compile(r"\s+(?:và|hoặc|,)\s+", flags=re.IGNORECASE)
_NEG_SUB_UNACCENTED_RE = re.compile(r"\s+(?:va|hoac|,)\s+", flags=re.IGNORECASE)


def decompose_vietnamese_attributes(query: str) -> list[str]:
    """Tách câu mô tả tiếng Việt đa thuộc tính theo từ nối tự nhiên (phân biệt câu có dấu & không dấu).

    - Câu có dấu: chỉ tách theo từ nối có dấu ('có', 'với', 'và', 'kèm', 'cùng') để không cắt nhầm
      các từ như 'bánh kem', 'cung điện', 'nhà cổ'.
    - Câu không dấu: tách theo từ nối không dấu kèm bảo vệ cụm danh từ ghép phổ biến ('pho co', 'banh kem', 'co gai').
    """
    cleaned = " ".join(query.strip().split())
    if not cleaned:
        return []
    splitter = _CONJ_ACCENTED_RE if has_vietnamese_accents(cleaned) else _CONJ_UNACCENTED_RE
    parts = [p.strip(" ,.;:-") for p in splitter.split(cleaned)]
    parts = [p for p in parts if len(p) >= 3]
    if len(parts) < 2:
        return []
    return parts[:4]


def parse_vietnamese_query(query: str) -> tuple[str, list[str], list[str]]:
    """Tách câu truy vấn tiếng Việt thành (phần khẳng định, các mệnh đề con khẳng định, các mệnh đề phủ định).

    Ví dụ: "phòng máy không có bảng trắng" -> ("phòng máy", [], ["bảng trắng"])
    """
    cleaned = " ".join(query.strip().split())
    if not cleaned:
        return "", [], []
    is_accented = has_vietnamese_accents(cleaned)
    neg_re = _NEG_ACCENTED_RE if is_accented else _NEG_UNACCENTED_RE
    sub_re = _NEG_SUB_ACCENTED_RE if is_accented else _NEG_SUB_UNACCENTED_RE

    neg_parts = neg_re.split(cleaned)
    pos_query = neg_parts[0].strip(" ,.;:-") if neg_parts else cleaned
    negated: list[str] = []
    for raw_neg in neg_parts[1:]:
        for sub in sub_re.split(raw_neg):
            c = sub.strip(" ,.;:-")
            if len(c) >= 2:
                negated.append(c)

    effective_pos = pos_query if pos_query else cleaned
    sub_clauses = decompose_vietnamese_attributes(effective_pos)
    return effective_pos, sub_clauses, negated[:3]


def tokenize_vi_ordered(text: str) -> tuple[str, ...]:
    return tuple(_WORD_RE.findall(text.lower()))


def tokenize_vi_ascii_ordered(text: str) -> tuple[str, ...]:
    return tuple(_WORD_RE.findall(strip_accents_vi(text)))


def extract_bigrams(tokens: tuple[str, ...]) -> frozenset[str]:
    if len(tokens) < 2:
        return frozenset()
    return frozenset(f"{tokens[i]} {tokens[i + 1]}" for i in range(len(tokens) - 1))


@dataclass(frozen=True)
class _CompiledPhrase:
    tokens: tuple[str, ...]
    single_tok: str | None
    bigram: str | None
    bigrams: frozenset[str]


def _compile_phrase(phrase: str, exact_accented: bool) -> _CompiledPhrase:
    toks = tokenize_vi_ordered(phrase) if exact_accented else tokenize_vi_ascii_ordered(phrase)
    return _CompiledPhrase(
        tokens=toks,
        single_tok=toks[0] if len(toks) == 1 else None,
        bigram=f"{toks[0]} {toks[1]}" if len(toks) == 2 else None,
        bigrams=extract_bigrams(toks) if len(toks) >= 3 else frozenset(),
    )


def _build_synonym_maps() -> tuple[
    dict[str, tuple[_CompiledPhrase, ...]],
    dict[str, tuple[_CompiledPhrase, ...]],
]:
    exact_raw: dict[str, set[str]] = {}
    ascii_raw: dict[str, set[str]] = {}
    for group in VI_SYNONYM_GROUPS:
        norm_group = [g.strip().lower() for g in group if g.strip()]
        ascii_group = [strip_accents_vi(g) for g in norm_group]
        for term in norm_group:
            bucket = exact_raw.setdefault(term, set())
            for other in norm_group:
                if other != term:
                    bucket.add(other)
        for a_term in ascii_group:
            a_bucket = ascii_raw.setdefault(a_term, set())
            for a_other in ascii_group:
                if a_other != a_term:
                    a_bucket.add(a_other)

    exact_compiled = {
        k: tuple(_compile_phrase(p, True) for p in sorted(v)) for k, v in exact_raw.items()
    }
    ascii_compiled = {
        k: tuple(_compile_phrase(p, False) for p in sorted(v)) for k, v in ascii_raw.items()
    }
    return exact_compiled, ascii_compiled


SYNONYMS_EXACT, SYNONYMS_ASCII = _build_synonym_maps()


def damerau_levenshtein_le1(a: str, b: str) -> bool:
    """Kiểm tra khoảng cách Damerau-Levenshtein <= 1 trong O(len) không cấp phát ma trận."""
    if a == b:
        return True
    la, lb = len(a), len(b)
    if abs(la - lb) > 1:
        return False

    if la == lb:
        diffs: list[int] = []
        for i in range(la):
            if a[i] != b[i]:
                diffs.append(i)
                if len(diffs) > 2:
                    return False
        if len(diffs) == 1:
            return True
        if len(diffs) == 2:
            i, j = diffs
            return j == i + 1 and a[i] == b[j] and a[j] == b[i]
        return False

    if la > lb:
        a, b = b, a
        la, lb = lb, la
    i = j = 0
    skipped = False
    while i < la and j < lb:
        if a[i] == b[j]:
            i += 1
            j += 1
        elif not skipped:
            skipped = True
            j += 1
        else:
            return False
    return True


def _resolve_typo_matches_in_vocab(token_ascii: str, vocab_ascii: frozenset[str]) -> frozenset[str]:
    """Tìm các từ trong từ vựng kho cách token_ascii tối đa 1 thao tác (chỉ gọi 1 lần cho từ ngoài từ điển)."""
    t_len = len(token_ascii)
    if t_len < 5 or not vocab_ascii:
        return frozenset()
    first_ch = token_ascii[0]
    second_ch = token_ascii[1]
    last_ch = token_ascii[-1]
    hits: list[str] = []
    for cand in vocab_ascii:
        c_len = len(cand)
        if abs(c_len - t_len) > 1 or c_len < 4:
            continue
        if cand[0] != first_ch and cand[-1] != last_ch and cand[0] != second_ch:
            continue
        if damerau_levenshtein_le1(token_ascii, cand):
            hits.append(cand)
    return frozenset(hits)


@dataclass(frozen=True)
class PreprocessedDoc:
    """Biểu diễn văn bản đã tách từ & bigram sẵn trên mỗi VectorRecord."""

    full_tokens: tuple[str, ...]
    full_token_set: frozenset[str]
    full_ascii: tuple[str, ...]
    full_ascii_set: frozenset[str]
    full_bigrams: frozenset[str]
    full_ascii_bigrams: frozenset[str]
    full_tf: dict[str, int]
    full_ascii_tf: dict[str, int]
    doc_len: int
    title_doc: PreprocessedDoc | None = None


def preprocess_doc(text: str, *, split_title: bool = True) -> PreprocessedDoc:
    cleaned = text.strip()
    full_tokens = tokenize_vi_ordered(cleaned)
    full_ascii = tokenize_vi_ascii_ordered(cleaned)

    tf: dict[str, int] = {}
    for t in full_tokens:
        tf[t] = tf.get(t, 0) + 1
    ascii_tf: dict[str, int] = {}
    for t in full_ascii:
        ascii_tf[t] = ascii_tf.get(t, 0) + 1

    title_doc: PreprocessedDoc | None = None
    if split_title and ". " in cleaned:
        title_part = cleaned.split(". ", 1)[0].strip()
        if title_part:
            title_doc = preprocess_doc(title_part, split_title=False)

    return PreprocessedDoc(
        full_tokens=full_tokens,
        full_token_set=frozenset(full_tokens),
        full_ascii=full_ascii,
        full_ascii_set=frozenset(full_ascii),
        full_bigrams=extract_bigrams(full_tokens),
        full_ascii_bigrams=extract_bigrams(full_ascii),
        full_tf=tf,
        full_ascii_tf=ascii_tf,
        doc_len=len(full_tokens),
        title_doc=title_doc,
    )


@dataclass(frozen=True)
class _PreparedTokenItem:
    idx: int
    tok: str
    a_tok: str
    w_e: float
    w_a: float
    typo_candidates: frozenset[str]  # Non-empty only if OOV in corpus mode
    allow_doc_typo_scan: bool  # Fallback for standalone single-doc scoring without corpus vocab


@dataclass(frozen=True)
class PreparedClause:
    """Truy vấn đơn đã tiền xử lý 1 lần (tokens, trọng số IDF, bigrams, cụm đồng nghĩa, typo OOV)."""

    q_len: int
    query_has_accents: bool
    items: tuple[_PreparedTokenItem, ...]
    exact_den: float
    ascii_den: float
    content_bi_spans: tuple[tuple[int, str, str], ...]
    synonym_spans: tuple[tuple[tuple[int, ...], tuple[_CompiledPhrase, ...]], ...]
    use_bm25_tf: bool


@dataclass(frozen=True)
class PreparedQuery:
    """Truy vấn đầy đủ (gồm câu chính + các mệnh đề con) chuẩn bị đúng 1 lần trước vòng lặp kho ảnh."""

    full_clause: PreparedClause
    sub_clauses: tuple[PreparedClause, ...]
    avg_dl: float


def _token_weight(token: str, is_ascii: bool, idf_map: dict[str, float] | None) -> float:
    stop_set = VI_STOPWORDS_ASCII if is_ascii else VI_STOPWORDS
    base_idf = idf_map.get(token, 1.5) if idf_map else 1.0
    if token in stop_set:
        return 0.20 * min(base_idf, 1.0)
    return max(0.5, base_idf)


def prepare_clause(
    text: str,
    idf_exact: dict[str, float] | None = None,
    idf_ascii: dict[str, float] | None = None,
    vocab_ascii: frozenset[str] | None = None,
) -> PreparedClause:
    q_tokens = tokenize_vi_ordered(text)
    q_ascii = tokenize_vi_ascii_ordered(text)
    q_accented = has_vietnamese_accents(text)

    items: list[_PreparedTokenItem] = []
    exact_den = 0.0
    ascii_den = 0.0
    seen_exact: set[str] = set()

    for idx, tok in enumerate(q_tokens):
        if tok in seen_exact:
            continue
        seen_exact.add(tok)
        a_tok = q_ascii[idx] if idx < len(q_ascii) else strip_accents_vi(tok)
        w_e = _token_weight(tok, False, idf_exact)
        w_a = _token_weight(a_tok, True, idf_ascii)
        exact_den += w_e
        ascii_den += w_a

        if vocab_ascii is not None:
            # Trong chế độ kho ảnh: chỉ tìm ứng viên typo 1 lần duy nhất nếu từ thực sự không có trong từ điển kho
            if len(a_tok) >= 5 and a_tok not in vocab_ascii:
                typos = _resolve_typo_matches_in_vocab(a_tok, vocab_ascii)
            else:
                typos = frozenset()
            allow_scan = False
        else:
            typos = frozenset()
            allow_scan = len(a_tok) >= 5

        items.append(_PreparedTokenItem(idx, tok, a_tok, w_e, w_a, typos, allow_scan))

    content_bi_spans: list[tuple[int, str, str]] = []
    seen_bi: set[str] = set()
    for i in range(len(q_tokens) - 1):
        t1, t2 = q_tokens[i], q_tokens[i + 1]
        a1 = q_ascii[i] if i < len(q_ascii) else strip_accents_vi(t1)
        a2 = q_ascii[i + 1] if (i + 1) < len(q_ascii) else strip_accents_vi(t2)
        if (t1 in VI_STOPWORDS or t2 in VI_STOPWORDS) or (
            not q_accented and (a1 in VI_STOPWORDS_ASCII or a2 in VI_STOPWORDS_ASCII)
        ):
            continue
        bg = f"{t1} {t2}"
        if bg in seen_bi:
            continue
        seen_bi.add(bg)
        content_bi_spans.append((i, bg, f"{a1} {a2}"))

    # Quét sẵn các cụm n-gram (4..1) của câu truy vấn có trong từ điển đồng nghĩa (chỉ chạy 1 lần!)
    source_tokens = q_tokens if q_accented else q_ascii
    syn_map = SYNONYMS_EXACT if q_accented else SYNONYMS_ASCII
    n = len(source_tokens)
    syn_spans: list[tuple[tuple[int, ...], tuple[_CompiledPhrase, ...]]] = []
    for gram in (4, 3, 2, 1):
        if n < gram:
            continue
        for i in range(n - gram + 1):
            phrase = " ".join(source_tokens[i : i + gram])
            compiled_syns = syn_map.get(phrase)
            if compiled_syns:
                syn_spans.append((tuple(range(i, i + gram)), compiled_syns))

    return PreparedClause(
        q_len=len(q_tokens),
        query_has_accents=q_accented,
        items=tuple(items),
        exact_den=exact_den,
        ascii_den=ascii_den,
        content_bi_spans=tuple(content_bi_spans),
        synonym_spans=tuple(syn_spans),
        use_bm25_tf=idf_exact is not None,
    )


def prepare_query(
    query: str,
    sub_clauses: list[str],
    idf_exact: dict[str, float] | None = None,
    idf_ascii: dict[str, float] | None = None,
    vocab_ascii: frozenset[str] | None = None,
    avg_dl: float = 14.0,
) -> PreparedQuery:
    full_c = prepare_clause(query, idf_exact, idf_ascii, vocab_ascii)
    sub_cs = (
        tuple(prepare_clause(c, idf_exact, idf_ascii, vocab_ascii) for c in sub_clauses if c.strip())
        if len(sub_clauses) >= 2
        else ()
    )
    return PreparedQuery(full_clause=full_c, sub_clauses=sub_cs, avg_dl=avg_dl)


def _compiled_phrase_in_doc(cp: _CompiledPhrase, doc: PreprocessedDoc, exact_accented: bool) -> bool:
    target_set = doc.full_token_set if exact_accented else doc.full_ascii_set
    if cp.single_tok is not None:
        return cp.single_tok in target_set
    target_bigrams = doc.full_bigrams if exact_accented else doc.full_ascii_bigrams
    if cp.bigram is not None:
        return cp.bigram in target_bigrams
    if not all(t in target_set for t in cp.tokens):
        return False
    return bool(cp.bigrams & target_bigrams)


def _bm25_tf_factor(tf: int, doc_len: int, avg_dl: float) -> float:
    """Hệ số bão hòa BM25 TF trong [0.90, 1.0], giữ 1 lần khớp chính xác đạt >= 0.92."""
    if tf <= 0:
        return 0.0
    dl_norm = 0.65 + 0.35 * (max(1, doc_len) / avg_dl)
    raw = (tf * 2.2) / (tf + 1.2 * dl_norm)
    sat = raw / 2.2
    return 0.90 + 0.10 * (1.0 if sat >= 1.0 else sat)


def _score_prepared_clause(pc: PreparedClause, doc: PreprocessedDoc, avg_dl: float) -> float:
    if not pc.items or (not doc.full_token_set and not doc.full_ascii_set):
        return 0.0

    # 1. Kiểm tra nhanh cụm đồng nghĩa (chỉ duyệt danh sách ngắn syn_spans đã biên dịch sẵn)
    syn_matched: set[int] = set()
    if pc.synonym_spans:
        exact_acc = pc.query_has_accents
        for span_indices, compiled_syns in pc.synonym_spans:
            if all(k in syn_matched for k in span_indices):
                continue
            for cp in compiled_syns:
                if _compiled_phrase_in_doc(cp, doc, exact_acc):
                    syn_matched.update(span_indices)
                    break

    # 2. Tính độ phủ BM25-IDF + đồng nghĩa + typo OOV trong O(len(query))
    exact_num = 0.0
    ascii_num = 0.0
    doc_tok_set = doc.full_token_set
    doc_asc_set = doc.full_ascii_set
    doc_tf = doc.full_tf
    doc_atf = doc.full_ascii_tf
    doc_len = doc.doc_len
    use_tf = pc.use_bm25_tf

    for item in pc.items:
        typo_hit: bool | None = None

        if item.tok in doc_tok_set:
            tf_f = _bm25_tf_factor(doc_tf.get(item.tok, 1), doc_len, avg_dl) if use_tf else 1.0
            exact_num += item.w_e * tf_f
        elif item.idx in syn_matched:
            exact_num += item.w_e * 0.82
        elif item.typo_candidates:
            typo_hit = not item.typo_candidates.isdisjoint(doc_asc_set)
            if typo_hit:
                exact_num += item.w_e * 0.72
        elif item.allow_doc_typo_scan:
            typo_hit = bool(_resolve_typo_matches_in_vocab(item.a_tok, doc_asc_set))
            if typo_hit:
                exact_num += item.w_e * 0.72

        if item.a_tok in doc_asc_set:
            tf_f = _bm25_tf_factor(doc_atf.get(item.a_tok, 1), doc_len, avg_dl) if use_tf else 1.0
            ascii_num += item.w_a * tf_f
        elif item.idx in syn_matched:
            ascii_num += item.w_a * 0.82
        elif item.typo_candidates:
            if typo_hit is None:
                typo_hit = not item.typo_candidates.isdisjoint(doc_asc_set)
            if typo_hit:
                ascii_num += item.w_a * 0.72
        elif item.allow_doc_typo_scan:
            if typo_hit is None:
                typo_hit = bool(_resolve_typo_matches_in_vocab(item.a_tok, doc_asc_set))
            if typo_hit:
                ascii_num += item.w_a * 0.72

    exact_score = (exact_num / pc.exact_den) if pc.exact_den > 0.0 else 0.0
    ascii_score = (ascii_num / pc.ascii_den) if pc.ascii_den > 0.0 else 0.0

    if pc.query_has_accents:
        unigram_score = exact_score if exact_score >= 0.20 * ascii_score else 0.20 * ascii_score
    else:
        unigram_score = exact_score if exact_score >= 0.94 * ascii_score else 0.94 * ascii_score

    # 3. Bigram phrase bonus (cộng dồn công bằng bigram khớp trực tiếp + bigram đồng nghĩa không trùng lặp)
    if pc.content_bi_spans:
        ascii_factor = 0.20 if pc.query_has_accents else 0.94
        bi_credit = 0.0
        for pos, bg, abg in pc.content_bi_spans:
            if bg in doc.full_bigrams:
                bi_credit += 1.0
            elif syn_matched and pos in syn_matched and (pos + 1) in syn_matched:
                bi_credit += 0.75
            elif abg in doc.full_ascii_bigrams:
                bi_credit += ascii_factor
        bi_score = bi_credit / len(pc.content_bi_spans)
        # Ưu tiên cụm từ ghép tiếng Việt liền kề (28%) và giảm mạnh điểm khớp âm tiết rời lẻ loi ('xe máy' ≠ 'phòng máy', 'bảng mạch' ≠ 'bảng trắng')
        base_score = 0.72 * unigram_score + 0.28 * bi_score
        if bi_score == 0.0 and unigram_score < 0.85:
            base_score *= 0.55
    else:
        base_score = unigram_score

    return 1.0 if base_score > 1.0 else base_score


def score_prepared_query_on_doc(pq: PreparedQuery, doc: PreprocessedDoc) -> float:
    """Chấm điểm câu truy vấn đã tiền xử lý trên một PreprocessedDoc (có ưu tiên tiêu đề + Gödel t-norm)."""
    if not doc.full_token_set and not doc.full_ascii_set:
        return 0.0

    def _eval_part(part: PreprocessedDoc) -> float:
        full_recall = _score_prepared_clause(pq.full_clause, part, pq.avg_dl)
        if len(pq.sub_clauses) >= 2:
            recalls = [_score_prepared_clause(sc, part, pq.avg_dl) for sc in pq.sub_clauses if sc.items]
            if recalls:
                return 0.25 * full_recall + 0.25 * (sum(recalls) / len(recalls)) + 0.50 * min(recalls)
        return full_recall

    full_score = _eval_part(doc)
    if doc.title_doc is not None:
        return 0.70 * full_score + 0.30 * _eval_part(doc.title_doc)
    return full_score


def clause_lexical_score_doc(
    query: str,
    sub_clauses: list[str],
    doc: PreprocessedDoc,
    idf_exact: dict[str, float] | None = None,
    idf_ascii: dict[str, float] | None = None,
    avg_dl: float = 14.0,
) -> float:
    """Hàm tiện ích một bước cho đơn văn bản / unit test."""
    pq = prepare_query(query, sub_clauses, idf_exact, idf_ascii, None, avg_dl)
    return score_prepared_query_on_doc(pq, doc)


def compute_corpus_idf(
    docs: list[PreprocessedDoc],
) -> tuple[dict[str, float], dict[str, float], frozenset[str], float]:
    """Tính sẵn bảng BM25 IDF toàn kho, tập từ vựng ASCII (để phát hiện OOV typo), và độ dài TB."""
    n_docs = len(docs)
    if n_docs == 0:
        return {}, {}, frozenset(), 14.0

    df_exact: dict[str, int] = {}
    df_ascii: dict[str, int] = {}
    total_len = 0
    for d in docs:
        total_len += d.doc_len
        for tok in d.full_token_set:
            df_exact[tok] = df_exact.get(tok, 0) + 1
        for tok in d.full_ascii_set:
            df_ascii[tok] = df_ascii.get(tok, 0) + 1

    idf_exact = {
        tok: math.log(1.0 + (n_docs - df + 0.5) / (df + 0.5))
        for tok, df in df_exact.items()
    }
    idf_ascii = {
        tok: math.log(1.0 + (n_docs - df + 0.5) / (df + 0.5))
        for tok, df in df_ascii.items()
    }
    vocab_ascii = frozenset(df_ascii.keys())
    avg_dl = max(1.0, total_len / n_docs)
    return idf_exact, idf_ascii, vocab_ascii, avg_dl
