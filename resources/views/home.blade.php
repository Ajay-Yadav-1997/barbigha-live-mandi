<!DOCTYPE html>
<html lang="hi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Bihar Local Live Mandi | डिजिटल मंडी • स्मार्ट बाज़ार • समृद्ध बिहार</title>
  <meta name="description" content="बिहार का स्थानीय डिजिटल कृषि एवं व्यापार मंच। किसान, व्यापारी और ग्राहक सभी के लिए एक ही प्लेटफॉर्म।" />
  <link rel="stylesheet" href="{{ asset('css/style.css') }}" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🌾</text></svg>" />
</head>
<body>

  <!-- Top Banner -->
  <div class="top-banner">
    🌾 मंडी भाव देखें, फसल की लिस्टिंग करें और खरीद-बिक्री के ऑफर संभालें • स्थानीय मंडी, समृद्ध बिहार
  </div>

  <!-- Header -->
  <header class="header">
    <div class="header-inner">
      <a href="{{ route('home') }}" class="logo">
        <div class="logo-icon">🌾</div>
        <div>Bihar Local <span>Live Mandi</span></div>
      </a>

      <nav class="nav">
        <a href="#home" class="active">🏠 होम</a>
        <a href="#rates">📊 मंडी भाव</a>
        <a href="#buy-sell">🛒 खरीद / बिक्री</a>
        <a href="#directory">🏪 स्थानीय बाज़ार</a>
        <a href="#education">📚 कृषि जानकारी</a>
        <a href="#map">🗺️ बरबीघा</a>
        <a href="#auction">⚡ ऑफर</a>
        <a href="#support">💬 सहायता</a>
      </nav>

      <div class="header-actions">
        <a class="cart-btn" href="{{ route('market') }}" title="फसल बाज़ार">🛒</a>
        @auth
          <a class="btn btn-primary" href="{{ route('dashboard') }}">मेरा डैशबोर्ड</a>
        @else
          <a class="btn btn-primary" href="{{ route('login') }}">लॉगिन / रजिस्टर</a>
        @endauth
        <button class="mobile-menu-btn" id="mobile-menu-btn">☰</button>
      </div>
    </div>
  </header>

  <!-- Mobile Nav -->
  <div class="mobile-nav" id="mobile-nav">
    <button class="mobile-nav-close" id="mobile-nav-close">✕</button>
    <a href="#home">🏠 होम</a>
    <a href="#rates">📊 मंडी भाव</a>
    <a href="#buy-sell">🛒 खरीद / बिक्री</a>
    <a href="#directory">🏪 स्थानीय बाज़ार</a>
    <a href="#education">📚 कृषि जानकारी</a>
    <a href="#map">🗺️ बरबीघा</a>
    <a href="#auction">⚡ ऑफर</a>
    <a href="#support">💬 सहायता</a>
    @auth
      <a href="{{ route('dashboard') }}" class="btn btn-primary" style="margin-top:12px;text-align:center">मेरा डैशबोर्ड</a>
      <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn-outline" style="margin-top:8px;width:100%;justify-content:center">लॉगआउट</button>
      </form>
    @else
      <a href="{{ route('login') }}" class="btn btn-primary" style="margin-top:12px;text-align:center">लॉगिन / रजिस्टर</a>
    @endauth
  </div>

  <!-- Hero -->
  <section class="hero" id="home">
    <div class="hero-inner">
      <div class="hero-content">
        <h1>बरबीघा का <span>डिजिटल</span> कृषि एवं व्यापार मंच</h1>
        <p>किसान अपनी फसल सूचीबद्ध करें, खरीदार उपलब्ध फसलें खोजें और दोनों पक्ष सीधे ऑफर के जरिए सौदे पर बात करें।</p>
        <div class="hero-badges">
          <span class="badge">📡 Digital Mandi</span>
          <span class="badge">🏪 Smart Bazaar</span>
          <span class="badge">🚀 Viksit Bihar</span>
        </div>
        <div class="hero-cta">
          <a href="#rates" class="btn btn-accent" style="padding:14px 28px;font-size:16px">आज की दरें देखें →</a>
          <a href="#buy-sell" class="btn btn-outline" style="padding:14px 28px;font-size:16px;border-color:white;color:white">खरीदें / बेचें</a>
        </div>
      </div>
      <div class="hero-image">
        <div class="hero-image-placeholder">
          🚜🌾
          <p>मंडी भाव • फसल बाज़ार</p>
          <p style="font-size:13px;opacity:0.7">बरबीघा · बिहार</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Stats -->
  <div class="stats-bar">
    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-value">{{ number_format($stats['farmers']) }}</div>
        <div class="stat-label">पंजीकृत किसान</div>
      </div>
      <div class="stat-item">
        <div class="stat-value">{{ number_format($stats['buyers']) }}</div>
        <div class="stat-label">व्यापारी</div>
      </div>
      <div class="stat-item">
        <div class="stat-value">{{ number_format($stats['active_listings']) }}</div>
        <div class="stat-label">सक्रिय फसल लिस्टिंग</div>
      </div>
      <div class="stat-item">
        <div class="stat-value" id="rate-stat">—</div>
        <div class="stat-label">उपलब्ध मंडी भाव</div>
      </div>
    </div>
  </div>

  <div class="container">

    <!-- ===== LIVE RATES ===== -->
    <section id="rates">
      <div class="section-title">
        <h2><span class="icon">📊</span> बिहार के मंडी भाव</h2>
        <div class="live-badge" id="rate-status"><span class="live-dot"></span> भाव लोड हो रहे हैं</div>
      </div>

      <div class="rates-card">
        <div class="category-tabs">
          <button class="cat-tab active" data-cat="all" onclick="filterCategory('all', this)">सभी</button>
          <button class="cat-tab" data-cat="धान" onclick="filterCategory('धान', this)">धान</button>
          <button class="cat-tab" data-cat="चावल" onclick="filterCategory('चावल', this)">चावल</button>
          <button class="cat-tab" data-cat="गेहूँ" onclick="filterCategory('गेहूँ', this)">गेहूँ</button>
          <button class="cat-tab" data-cat="मक्का" onclick="filterCategory('मक्का', this)">मक्का</button>
          <button class="cat-tab" data-cat="सब्जी" onclick="filterCategory('सब्जी', this)">सब्जी</button>
          <button class="cat-tab" data-cat="अन्य" onclick="filterCategory('अन्य', this)">अन्य</button>
        </div>
        <div class="rate-search-wrap">
          <label for="rate-search">फसल या मंडी खोजें</label>
          <input id="rate-search" class="rate-search" type="search"
            placeholder="जैसे: Bottle gourd, गेहूँ, Daunagar"
            autocomplete="off">
        </div>
        <div class="rates-table-wrap">
          <table>
            <thead>
              <tr>
                <th>उत्पाद</th>
                <th>न्यूनतम दर</th>
                <th>मॉडल दर</th>
                <th>अधिकतम दर</th>
                <th>मंडी / ज़िला</th>
                <th>आवक दिनांक</th>
                <th>कार्रवाई</th>
              </tr>
            </thead>
            <tbody id="rates-body">
              <!-- Filled by JS -->
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== TWO COLUMN: Listings + Calculator ===== -->
    <div class="two-col" id="buy-sell">
      <!-- Buy / Sell Listings -->
      <div>
        <div class="section-title">
          <h2><span class="icon">🛒</span> खरीदें / बेचें – सक्रिय फसल लिस्टिंग</h2>
        </div>
        <div class="card">
          <div style="display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap">
            <button class="cat-tab listing-filter active" onclick="filterListings('all', this)">सभी</button>
            <button class="cat-tab listing-filter" onclick="filterListings('धान', this)">धान</button>
            <button class="cat-tab listing-filter" onclick="filterListings('गेहूँ', this)">गेहूँ</button>
            <button class="cat-tab listing-filter" onclick="filterListings('मक्का', this)">मक्का</button>
            <button class="cat-tab listing-filter" onclick="filterListings('चावल', this)">चावल</button>
            <a class="cat-tab" href="{{ route('market') }}">सभी लिस्टिंग देखें →</a>
          </div>
          <div class="listings-grid" id="listings-grid">
            <!-- Filled by JS -->
          </div>
        </div>
      </div>

      <!-- Calculator -->
      <div>
        <div class="section-title">
          <h2><span class="icon">🧮</span> खरीद लागत कैलकुलेटर</h2>
        </div>
        <div class="card">
          <div class="calc-form">
            <div class="form-group">
              <label>मात्रा (क्विंटल)</label>
              <input type="number" id="calc-qty" value="1" min="0" step="0.01" />
            </div>
            <div class="form-group">
              <label>प्रति क्विंटल दर (₹)</label>
              <input type="number" id="calc-rate" value="0" min="0" step="0.01" />
            </div>
            <div class="form-group">
              <label>परिवहन खर्च (₹)</label>
              <input type="number" id="calc-transport" value="0" min="0" step="0.01" />
            </div>
            <div class="form-group">
              <label>मजदूरी / लोडिंग (₹)</label>
              <input type="number" id="calc-labor" value="0" min="0" step="0.01" />
            </div>
            <div class="form-group">
              <label>अन्य खर्च (₹)</label>
              <input type="number" id="calc-other" value="0" min="0" step="0.01" />
            </div>
            <button class="btn btn-primary" style="width:100%;padding:14px" onclick="calculateCost()">गणना करें</button>
          </div>
          <div class="calc-result">
            <div style="font-size:13px;color:var(--text-muted);margin-bottom:4px">कुल लागत</div>
            <div class="total" id="calc-total">₹0</div>
            <div class="calc-breakdown">
              <div><span>फसल की कीमत</span><span id="calc-material">₹0</span></div>
              <div><span>परिवहन</span><span id="calc-transport-out">₹0</span></div>
              <div><span>मजदूरी / लोडिंग</span><span id="calc-labor-out">₹0</span></div>
              <div><span>अन्य</span><span id="calc-other-out">₹0</span></div>
              <div style="margin-top:8px;font-weight:700;color:var(--primary)">
                <span>प्रति क्विंटल प्रभावी लागत</span>
                <span id="calc-per-unit">₹0</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== MARKETPLACE INFORMATION ===== -->
    <div class="three-col" style="margin-top:32px">
      <!-- Offer workflow -->
      <div id="auction">
        <div class="auction-card">
          <div class="auction-header">
            <span style="font-weight:700">🤝 पारदर्शी खरीद-बिक्री</span>
            <span class="badge">ऑफर प्रक्रिया</span>
          </div>
          <div class="auction-product">अपनी शर्तों पर सौदा करें</div>
          <div class="auction-meta">खरीदार लिस्टिंग पर भाव भेजते हैं। किसान ऑफर देखकर स्वीकार या मना कर सकते हैं।</div>
          <div class="auction-timer">
            <div style="font-size:12px;opacity:0.8;margin-bottom:4px">हर ऑफर का हिसाब साफ़</div>
            <div class="timer-value">₹</div>
          </div>
          <div class="bid-list">
            <div class="bid-item"><span>फसल की मात्रा</span><span>क्विंटल में</span></div>
            <div class="bid-item"><span>परिवहन / लोडिंग</span><span>अलग दिखेगा</span></div>
            <div class="bid-item"><span>अंतिम निर्णय</span><span>किसान का</span></div>
          </div>
          <a class="btn btn-accent" href="{{ route('market') }}">फसल बाज़ार देखें</a>
        </div>
      </div>

      <!-- Market data status -->
      <div>
        <div class="card" style="height:100%">
          <div class="card-header">
            <h3>📈 मंडी डेटा</h3>
          </div>
          <div style="font-size:13px;color:var(--text-muted);margin-bottom:8px">भाव उपलब्ध डेटा स्रोत से लोड होते हैं।</div>
          <div class="chart-placeholder" id="price-chart" role="status">
            लाइव भाव उपलब्ध होने पर यहां दिखेंगे।
          </div>
          <div class="chart-legend">
            <span id="rate-source">डेटा स्रोत की जाँच जारी है।</span>
            <a href="#rates" style="color:var(--primary);font-weight:700">भाव देखें ↑</a>
          </div>
        </div>
      </div>

      <!-- Business directory status -->
      <div id="directory">
        <div class="card" style="height:100%">
          <div class="card-header">
            <h3>🏪 स्थानीय व्यापार सूची</h3>
            <a href="{{ route('register') }}" style="font-size:13px;color:var(--primary);font-weight:600">जुड़ें →</a>
          </div>
          <div class="dir-grid" style="grid-template-columns:1fr 1fr">
            <div class="dir-card">
              <div class="dir-icon">🌾</div>
              <div class="dir-name">किसान</div>
              <div class="dir-cat">{{ number_format($stats['farmers']) }} पंजीकृत</div>
            </div>
            <div class="dir-card">
              <div class="dir-icon">🏪</div>
              <div class="dir-name">खरीदार</div>
              <div class="dir-cat">{{ number_format($stats['buyers']) }} पंजीकृत</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== MAP ===== -->
    <section class="map-section" id="map">
      <div class="map-header">
        <h3 style="font-size:1.2rem;font-weight:700">🗺️ बरबीघा स्थानीय बाज़ार</h3>
      </div>
      <div class="map-placeholder">
        <div class="map-content">
          <div class="big-icon">🗺️</div>
          <h3 style="color:#1a7a3a;margin-bottom:8px">बरबीघा, शेखपुरा, बिहार</h3>
          <p style="color:#2e7d32;font-size:14px">सत्यापित मंडी और दुकान की जानकारी उपलब्ध होने पर यहां दिखाई जाएगी।</p>
        </div>
      </div>
    </section>

    <!-- ===== HOW IT WORKS ===== -->
    <section id="education" style="margin-top:40px">
      <div class="section-title">
        <h2><span class="icon">📚</span> मंडी का उपयोग कैसे करें</h2>
        <a href="{{ route('market') }}" class="btn btn-outline" style="padding:8px 16px;font-size:13px">फसलें देखें</a>
      </div>
      <div class="listings-grid">
        <div class="listing-card">
          <span class="listing-type type-buy">किसान</span>
          <div class="listing-title">अपनी फसल सूचीबद्ध करें</div>
          <div class="listing-meta">मात्रा, गाँव और अपेक्षित भाव दर्ज करें।</div>
          <a class="btn btn-primary" style="width:100%;margin-top:8px;justify-content:center" href="{{ route('register') }}">किसान खाता बनाएँ</a>
        </div>
        <div class="listing-card">
          <span class="listing-type type-buy">खरीदार</span>
          <div class="listing-title">उपलब्ध फसलें खोजें</div>
          <div class="listing-meta">फसल और गाँव के अनुसार लिस्टिंग खोजें।</div>
          <a class="btn btn-primary" style="width:100%;margin-top:8px;justify-content:center" href="{{ route('market') }}">फसल बाज़ार खोलें</a>
        </div>
        <div class="listing-card">
          <span class="listing-type type-buy">पारदर्शी सौदा</span>
          <div class="listing-title">ऑफर की तुलना करें</div>
          <div class="listing-meta">ऑफर स्वीकार करने पर लेन-देन रिकॉर्ड बनता है।</div>
          <a class="btn btn-primary" style="width:100%;margin-top:8px;justify-content:center" href="{{ route('login') }}">लॉगिन करें</a>
        </div>
      </div>
    </section>

    <!-- ===== APP PROMO ===== -->
    <div class="app-promo">
      <div>
        <h2>हर डिवाइस पर Bihar Local Live Mandi</h2>
        <p>मोबाइल या कंप्यूटर से फसलें देखें, फोन नंबर से लॉगिन करें और किसानों व खरीदारों के बीच सीधे ऑफर भेजें।</p>
        <div class="app-features">
          <div class="app-feature"><span>✓</span> फोन नंबर से लॉगिन</div>
          <div class="app-feature"><span>✓</span> फसल लिस्टिंग</div>
          <div class="app-feature"><span>✓</span> खरीदार के ऑफर</div>
          <div class="app-feature"><span>✓</span> लेन-देन रिकॉर्ड</div>
        </div>
        <div class="app-buttons">
          <a href="{{ route('register') }}" class="store-btn">खाता बनाएँ →</a>
          <a href="{{ route('market') }}" class="store-btn">फसल बाज़ार देखें →</a>
        </div>
      </div>
      <div class="app-mockup">📱</div>
    </div>

    <!-- Support -->
    <section id="support" style="margin-top:40px;text-align:center">
      <div class="card" style="padding:40px">
        <h2 style="margin-bottom:12px">💬 सहायता एवं समर्थन</h2>
        <p style="color:var(--text-muted);margin-bottom:24px;max-width:500px;margin-left:auto;margin-right:auto">
          किसान या खरीदार के रूप में जुड़ें और अपने डैशबोर्ड से लिस्टिंग तथा ऑफर संभालें।
        </p>
        <div style="display:flex;gap:16px;justify-content:center;flex-wrap:wrap">
          <a href="{{ route('register') }}" class="btn btn-primary">खाता बनाएँ</a>
          <a href="{{ route('login') }}" class="btn btn-outline">लॉगिन करें</a>
        </div>
      </div>
    </section>

  </div>

  <!-- Footer -->
  <footer class="footer">
    <div class="footer-inner">
      <div class="footer-brand">
        <h3>🌾 Bihar Local Live Mandi</h3>
        <p>बरबीघा और आसपास के किसानों तथा खरीदारों के लिए डिजिटल फसल बाज़ार।</p>
        <div style="display:flex;gap:12px;margin-top:16px">
          <span style="background:rgba(255,255,255,0.1);padding:8px 12px;border-radius:8px;font-size:13px">🍃 किसानों के लिए डिजिटल बाज़ार</span>
        </div>
      </div>
      <div>
        <h4>त्वरित लिंक</h4>
        <ul>
          <li><a href="#rates">मंडी भाव</a></li>
          <li><a href="#buy-sell">खरीद / बिक्री</a></li>
          <li><a href="#auction">ऑफर प्रक्रिया</a></li>
          <li><a href="#directory">मंडी समुदाय</a></li>
          <li><a href="#map">बरबीघा की जानकारी</a></li>
        </ul>
      </div>
      <div>
        <h4>सेवाएं</h4>
        <ul>
          <li><a href="#rates">मंडी भाव</a></li>
          <li><a href="{{ route('market') }}">फसल बाज़ार</a></li>
          <li><a href="{{ route('register') }}">खाता बनाएँ</a></li>
          <li><a href="{{ route('login') }}">लॉगिन</a></li>
          <li><a href="#support">सपोर्ट</a></li>
        </ul>
      </div>
      <div>
        <h4>संपर्क</h4>
        <ul>
          <li>📍 बरबीघा, शेखपुरा, बिहार</li>
          <li>🔐 फोन नंबर से सुरक्षित लॉगिन</li>
          <li>🌾 किसानों और खरीदारों के लिए</li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <div style="display:flex;justify-content:center;gap:24px;flex-wrap:wrap;margin-bottom:12px">
        <span>🤝 व्यापार में पारदर्शिता</span>
        <span>📍 बरबीघा, शेखपुरा, बिहार</span>
        <span>🤝 किसानों और खरीदारों के बीच सीधे ऑफर</span>
      </div>
      © {{ now()->year }} Bihar Local Live Mandi. स्थानीय मंडी, समृद्ध बिहार.
    </div>
  </footer>

  <!-- Toast -->
  <div class="toast" id="toast"></div>

  <script src="{{ asset('js/live-mandi.js') }}" defer></script>
</body>
</html>