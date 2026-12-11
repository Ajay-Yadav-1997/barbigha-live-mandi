const formatCurrency = (value) => {
  const amount = Number(value);
  return Number.isFinite(amount) && amount > 0
    ? `₹${amount.toLocaleString("en-IN")}`
    : "—";
};

const categoryMatchers = {
  धान: /धान|paddy/i,
  चावल: /चावल|rice/i,
  गेहूँ: /गेहूँ|गेहूं|wheat/i,
  मक्का: /मक्का|maize|corn/i,
  सब्जी: /सब्जी|vegetable|आलू|potato|प्याज|onion|टमाटर|tomato/i,
};

let rateRows = [];
let cropListings = [];
let rateSearchTerm = "";

function setTableMessage(message) {
  const body = document.getElementById("rates-body");
  if (!body) return;

  const row = document.createElement("tr");
  const cell = document.createElement("td");
  cell.colSpan = 7;
  cell.textContent = message;
  row.appendChild(cell);
  body.replaceChildren(row);
}

function renderRates(category = "all") {
  const body = document.getElementById("rates-body");
  if (!body) return;

  const categoryRows = category === "all"
    ? rateRows
    : category === "अन्य"
      ? rateRows.filter((rate) => !Object.values(categoryMatchers).some((matcher) => matcher.test(rate.commodity || "")))
      : rateRows.filter((rate) => (categoryMatchers[category] || new RegExp(category, "i")).test(rate.commodity || ""));
  const search = rateSearchTerm.trim().toLocaleLowerCase();
  const rows = search
    ? categoryRows.filter((rate) => [
      rate.commodity,
      rate.variety,
      rate.market,
      rate.district,
      rate.state,
      rate.price_date,
      rate.min_price,
      rate.max_price,
    ].some((value) => String(value || "").toLocaleLowerCase().includes(search)))
    : categoryRows;

  body.replaceChildren();

  if (!rows.length) {
    const message = !rateRows.length
      ? "लाइव मंडी भाव अभी उपलब्ध नहीं हैं।"
      : search
        ? "आपकी खोज से मेल खाता कोई मंडी भाव नहीं मिला।"
        : "इस फसल के लिए अभी भाव उपलब्ध नहीं हैं।";
    setTableMessage(message);
    return;
  }

  rows.forEach((rate) => {
    const row = document.createElement("tr");
    const product = document.createElement("td");
    product.innerHTML = '<div class="product-cell"><div class="product-icon">🌾</div><div><div class="commodity"></div><div class="variety" style="font-size:12px;color:var(--text-muted);font-weight:400"></div></div></div>';
    product.querySelector(".commodity").textContent = rate.commodity || "फसल";
    product.querySelector(".variety").textContent = rate.variety || "बिहार";
    row.appendChild(product);

    [rate.min_price, rate.modal_price, rate.max_price].forEach((value) => {
      const cell = document.createElement("td");
      cell.className = "price";
      cell.textContent = formatCurrency(value);
      row.appendChild(cell);
    });

    const market = document.createElement("td");
    market.textContent = rate.market || rate.district || "बिहार";
    row.appendChild(market);

    const date = document.createElement("td");
    date.textContent = rate.price_date || "—";
    row.appendChild(date);

    const action = document.createElement("td");
    const link = document.createElement("a");
    link.className = "btn btn-primary";
    link.style.cssText = "padding:6px 12px;font-size:12px";
    link.href = `/market?crop=${encodeURIComponent(rate.commodity || "")}`;
    link.textContent = "लिस्टिंग";
    action.appendChild(link);
    row.appendChild(action);
    body.appendChild(row);
  });
}

async function loadRates() {
  const status = document.getElementById("rate-status");
  const source = document.getElementById("rate-source");

  try {
    const response = await fetch("/api/rates/bihar?limit=200", {
      headers: { Accept: "application/json" },
    });
    if (!response.ok) throw new Error(`Rates request failed (${response.status})`);

    const result = await response.json();
    rateRows = Array.isArray(result.data) ? result.data : [];
    renderRates(document.querySelector("#rates .cat-tab.active")?.dataset.cat || "all");

    if (status) {
      status.textContent = rateRows.length
        ? `● ${rateRows.length} भाव उपलब्ध`
        : "● अभी मंडी भाव उपलब्ध नहीं";
    }
    if (source) {
      source.textContent = rateRows.length
        ? `स्रोत: ${result.source || "मंडी डेटा"}`
        : "डेटा स्रोत में अभी भाव नहीं हैं।";
    }
    const rateStat = document.getElementById("rate-stat");
    if (rateStat) rateStat.textContent = rateRows.length.toLocaleString("en-IN");
  } catch (error) {
    console.error("Unable to load Bihar mandi rates.", error);
    setTableMessage("मंडी भाव लोड नहीं हो सके। कृपया थोड़ी देर बाद फिर कोशिश करें।");
    if (status) status.textContent = "● भाव उपलब्ध नहीं";
    if (source) source.textContent = "मंडी डेटा स्रोत से संपर्क नहीं हो सका।";
  }
}

function createListingCard(listing) {
  const card = document.createElement("article");
  card.className = "listing-card";

  const type = document.createElement("span");
  type.className = "listing-type type-sell";
  type.textContent = "बिक्री के लिए";
  card.appendChild(type);

  const title = document.createElement("div");
  title.className = "listing-title";
  title.textContent = [listing.crop_name, listing.crop_type].filter(Boolean).join(" · ");
  card.appendChild(title);

  const meta = document.createElement("div");
  meta.className = "listing-meta";
  meta.textContent = `मात्रा: ${listing.quantity_quintal || "—"} क्विंटल · स्थान: ${listing.village || "बरबीघा"}, ${listing.district || "शेखपुरा"}`;
  card.appendChild(meta);

  const price = document.createElement("div");
  price.className = "listing-price";
  price.textContent = listing.expected_price
    ? `${formatCurrency(listing.expected_price)} / क्विंटल`
    : "भाव के लिए किसान से संपर्क करें";
  card.appendChild(price);

  const link = document.createElement("a");
  link.className = "btn btn-primary";
  link.href = `/listings/${encodeURIComponent(listing.id)}`;
  link.textContent = "ऑफर देखें";
  card.appendChild(link);

  return card;
}

function renderListings(filter = "all") {
  const grid = document.getElementById("listings-grid");
  if (!grid) return;

  const matcher = categoryMatchers[filter];
  const rows = filter === "all"
    ? cropListings
    : cropListings.filter((listing) => {
      const crop = `${listing.crop_name || ""} ${listing.crop_type || ""}`;
      return matcher
        ? matcher.test(crop)
        : crop.toLocaleLowerCase("hi").includes(filter.toLocaleLowerCase("hi"));
    });

  grid.replaceChildren();
  if (!rows.length) {
    const empty = document.createElement("div");
    empty.className = "empty-state";
    empty.textContent = cropListings.length
      ? "इस फसल की कोई सक्रिय लिस्टिंग नहीं है।"
      : "अभी कोई सक्रिय फसल लिस्टिंग नहीं है। किसान खाता बनाकर अपनी फसल जोड़ें।";
    grid.appendChild(empty);
    return;
  }

  rows.forEach((listing) => grid.appendChild(createListingCard(listing)));
}

async function loadListings() {
  const grid = document.getElementById("listings-grid");
  if (!grid) return;

  try {
    const response = await fetch("/api/listings", {
      headers: { Accept: "application/json" },
    });
    if (!response.ok) throw new Error(`Listings request failed (${response.status})`);

    const result = await response.json();
    cropListings = Array.isArray(result.data) ? result.data : [];
    renderListings(document.querySelector(".listing-filter.active")?.textContent.trim() === "सभी"
      ? "all"
      : document.querySelector(".listing-filter.active")?.dataset.filter || "all");
  } catch (error) {
    console.error("Unable to load crop listings.", error);
    grid.replaceChildren();
    const message = document.createElement("div");
    message.className = "empty-state";
    message.textContent = "फसल लिस्टिंग लोड नहीं हो सकीं। कृपया थोड़ी देर बाद फिर कोशिश करें।";
    grid.appendChild(message);
  }
}

function filterCategory(category, button) {
  document.querySelectorAll("#rates .cat-tab").forEach((tab) => tab.classList.remove("active"));
  button.classList.add("active");
  renderRates(category);
}

function searchRates(value) {
  rateSearchTerm = value;
  renderRates(document.querySelector("#rates .cat-tab.active")?.dataset.cat || "all");
}

function filterListings(filter, button) {
  document.querySelectorAll(".listing-filter").forEach((tab) => tab.classList.remove("active"));
  button.classList.add("active");
  button.dataset.filter = filter;
  renderListings(filter);
}

function calculateCost() {
  const readValue = (id) => Math.max(0, Number.parseFloat(document.getElementById(id)?.value) || 0);
  const quantity = readValue("calc-qty");
  const rate = readValue("calc-rate");
  const transport = readValue("calc-transport");
  const labor = readValue("calc-labor");
  const other = readValue("calc-other");
  const material = quantity * rate;
  const total = material + transport + labor + other;
  const perUnit = quantity > 0 ? total / quantity : 0;
  const format = (amount) => `₹${amount.toLocaleString("en-IN", { maximumFractionDigits: 2 })}`;

  document.getElementById("calc-material").textContent = format(material);
  document.getElementById("calc-transport-out").textContent = format(transport);
  document.getElementById("calc-labor-out").textContent = format(labor);
  document.getElementById("calc-other-out").textContent = format(other);
  document.getElementById("calc-total").textContent = format(total);
  document.getElementById("calc-per-unit").textContent = format(perUnit);
}

document.addEventListener("DOMContentLoaded", () => {
  loadRates();
  loadListings();

  document.getElementById("rate-search")?.addEventListener("input", (event) => {
    searchRates(event.target.value);
  });

  ["calc-qty", "calc-rate", "calc-transport", "calc-labor", "calc-other"].forEach((id) => {
    document.getElementById(id)?.addEventListener("input", calculateCost);
  });
  calculateCost();

  const menu = document.getElementById("mobile-nav");
  document.getElementById("mobile-menu-btn")?.addEventListener("click", () => menu?.classList.add("active"));
  document.getElementById("mobile-nav-close")?.addEventListener("click", () => menu?.classList.remove("active"));
  menu?.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => menu.classList.remove("active"));
  });

  document.querySelectorAll('a[href^="#"]').forEach((link) => {
    link.addEventListener("click", (event) => {
      const target = document.querySelector(link.getAttribute("href"));
      if (!target) return;
      event.preventDefault();
      target.scrollIntoView({ behavior: "smooth", block: "start" });
      menu?.classList.remove("active");
    });
  });
});
