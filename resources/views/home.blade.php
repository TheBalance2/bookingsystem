<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">
  <meta name="theme-color" content="#0a1628">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.sheetjs.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob: https:; connect-src 'self' https://psgc.gitlab.io https://cdn.jsdelivr.net; frame-src 'self' blob: data:; object-src 'self' blob: data:; base-uri 'self'; form-action 'self';">
  <meta name="description" content="San Isidro College Digital Reservation System — Book campus facilities, classrooms, equipment, and vehicles online with real-time schedule availability.">
  <title>Digital Reservation System — San Isidro College</title>
  <link rel="icon" type="image/png" href="{{ asset('images/sic-header-logo.png') }}">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <!-- Bootstrap 5 Grid & Utilities -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-grid.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-utilities.min.css">

  <link rel="stylesheet" href="{{ asset('dist/home.min.css?v=26') }}">
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>

  <header>
    <nav class="navbar" id="navbar" aria-label="Primary navigation">
      <div class="nav-content d-flex align-items-center justify-content-between">
        <a href="{{ url('/') }}" class="nav-brand d-flex align-items-center">
          <img src="{{ asset('images/sic-header-logo.png') }}" alt="San Isidro College Seal" width="40" height="40" class="nav-logo" style="background: transparent; object-fit: contain;">
          <div class="nav-brand-text">
            <span class="nav-brand-name">San Isidro College</span>
            <span class="nav-brand-sub">Reservation System</span>
          </div>
        </a>

        <div class="nav-links" id="navLinks">
          <a href="{{ url('/') }}" class="active" aria-current="page">Home</a>
          <a href="#facilities-section">Facilities</a>
          <a href="#calendar-section">Calendar</a>
          <a href="{{ url('/portal') }}" class="nav-login-btn" id="navPortalBtn">Login</a>
          <a href="{{ url('/booking') }}" class="nav-cta">Book Now</a>
        </div>

        <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="navLinks">
          <span></span><span></span><span></span>
        </button>
      </div>
    </nav>
  </header>

  <main id="main-content">
    <section class="hero" id="hero" aria-labelledby="heroHeading">
      <div class="hero-bg" aria-hidden="true">
        <img src="{{ asset('images/campus-bg.jpg') }}" alt="" loading="eager" fetchpriority="high">
      </div>
      <div class="hero-overlay" aria-hidden="true"></div>

      <div class="container hero-container">
        <div class="hero-content">
          <div class="hero-eyebrow">
            <span class="dot" aria-hidden="true"></span>
            San Isidro College &middot; Malaybalay City
          </div>

          <h1 id="heroHeading">
            Campus Facilities &amp; <span class="highlight">Vehicle Reservations</span>
          </h1>

          <p class="hero-lead">
            Browse real-time venue schedules publicly, then sign in or create a requester account to submit internal or external reservation requests online and download your official request form.
          </p>

          <div class="hero-actions">
            <a href="{{ url('/booking') }}" class="btn btn-primary hero-btn-primary">
              Make a Reservation
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
            </a>
            <a href="#calendar-section" class="btn btn-secondary hero-btn-secondary">
              View Availability Calendar
            </a>
          </div>

          <div class="hero-steps" aria-label="How reservation works">
            <div class="hero-step">
              <span class="hero-step-num" aria-hidden="true">01</span>
              <div>
                <strong>Check Live Calendar</strong>
                <span>See open dates &amp; times</span>
              </div>
            </div>
            <div class="hero-step">
              <span class="hero-step-num" aria-hidden="true">02</span>
              <div>
                <strong>Sign In &amp; Submit Request</strong>
                <span>Internal or External account</span>
              </div>
            </div>
            <div class="hero-step">
              <span class="hero-step-num" aria-hidden="true">03</span>
              <div>
                <strong>Track &amp; Download PDF</strong>
                <span>Sent by email &amp; My Bookings</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <div id="facilitiesApp" v-cloak>
      <section class="section facilities-section" id="facilities-section" aria-labelledby="facilitiesHeading">
        <div class="container">
          <div class="section-header text-center">
            <span class="section-eyebrow">Campus Resources</span>
            <h2 id="facilitiesHeading">Available Facilities &amp; Venues</h2>
            <p>Explore our campus spaces available for academic, institutional, and external events. Select any venue to inspect capacity, photos, and amenities.</p>
          </div>

          <div class="facilities-grid row g-4" id="facilitiesGrid">
            <div class="col-12 col-md-6 col-lg-4 d-flex" v-for="f in facilities" :key="f.id">
              <article
                class="facility-card w-100 h-100"
                role="button"
                tabindex="0"
                :aria-label="'View details for ' + f.name"
                @click="openFacilityDetail(f)"
                @keydown.enter.prevent="openFacilityDetail(f)"
                @keydown.space.prevent="openFacilityDetail(f)"
              >
                <div class="facility-card-img">
                  <img v-if="getFirstImage(f)" :src="getFirstImage(f)" :alt="f.name" loading="lazy" width="400" height="240">
                  <div v-else class="fac-img-fallback" aria-hidden="true">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                  </div>
                  <div class="facility-card-name">
                    <h3>@{{ f.name }}</h3>
                    <span v-if="f.capacity" class="facility-card-capacity">@{{ f.capacity }}</span>
                  </div>
                </div>
                <div class="facility-card-body">
                  <p>@{{ f.description || 'Available for scheduled campus and institutional activities.' }}</p>
                  <div v-if="f.amenities && f.amenities.length > 0" class="facility-card-amenities">
                    <span v-for="a in f.amenities.slice(0, 3)" :key="a" class="amenity-chip">@{{ a }}</span>
                    <span v-if="f.amenities.length > 3" class="amenity-chip-more">+@{{ f.amenities.length - 3 }} more</span>
                  </div>
                </div>
                <div class="facility-card-footer">
                  <span class="facility-card-view">
                    View Details
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                  </span>
                </div>
              </article>
            </div>
          </div>
        </div>
      </section>

      <div
        class="modal-overlay"
        id="facilityDetailModal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facDetailTitle"
        :class="{ visible: modalVisible }"
        @click.self="closeFacilityDetailModal"
      >
        <div class="modal facility-detail-modal" v-if="selectedFacility">
          <div class="fac-detail-gallery" id="facDetailGallery">
            <img v-if="currentImage" class="fac-detail-main-img" :src="currentImage" :alt="selectedFacility.name">
            <div v-else class="fac-gallery-fallback" aria-hidden="true">No photo available</div>
            <button type="button" class="fac-detail-close" aria-label="Close facility details" @click="closeFacilityDetailModal">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
            <span v-if="galleryImages.length > 0" class="fac-gallery-counter" id="facGalleryCounter">@{{ counterText }}</span>
          </div>

          <div class="fac-detail-thumbs" id="facDetailThumbs" v-if="galleryImages.length > 1">
            <button
              type="button"
              v-for="(imgUrl, i) in galleryImages"
              :key="i"
              class="fac-thumb"
              :class="{ active: i === galleryIndex }"
              :aria-label="'Show photo ' + (i + 1) + ' of ' + galleryImages.length"
              @click="switchGalleryImage(i)"
            >
              <img :src="imgUrl" :alt="'Photo ' + (i + 1)">
            </button>
          </div>

          <div class="fac-detail-body">
            <h2 class="fac-detail-title" id="facDetailTitle">@{{ selectedFacility.name }}</h2>
            <div class="fac-detail-status"><span class="dot" aria-hidden="true"></span> Available</div>
            <p class="fac-detail-desc" id="facDetailDesc">@{{ selectedFacility.description || 'No description available.' }}</p>

            <div class="fac-detail-specs" id="facDetailSpecs">
              <div class="fac-spec-item" v-if="selectedFacility.capacity">
                <span class="spec-label">Capacity</span>
                <span class="spec-value">@{{ selectedFacility.capacity }}</span>
              </div>
              <div class="fac-spec-item">
                <span class="spec-label">Status</span>
                <span class="spec-value">@{{ selectedFacility.status }}</span>
              </div>
              <div class="fac-spec-item" v-if="galleryImages.length > 0">
                <span class="spec-label">Photos</span>
                <span class="spec-value">@{{ galleryImages.length }}</span>
              </div>
              <div class="fac-spec-item" v-if="selectedFacility.amenities && selectedFacility.amenities.length > 0">
                <span class="spec-label">Amenities</span>
                <span class="spec-value">@{{ selectedFacility.amenities.length }}</span>
              </div>
            </div>

            <div id="facDetailAmenitiesSection" v-if="selectedFacility.amenities && selectedFacility.amenities.length > 0">
              <div class="fac-detail-amenities-title">Amenities &amp; Features</div>
              <div class="fac-detail-amenities-grid" id="facDetailAmenities">
                <div class="fac-amenity-tag" v-for="a in selectedFacility.amenities" :key="a">@{{ a }}</div>
              </div>
            </div>

            <div class="fac-detail-actions d-flex align-items-center">
              <a :href="bookUrl" class="btn btn-primary" id="facDetailBookBtn">Book This Facility</a>
              <button type="button" class="btn btn-outline" @click="closeFacilityDetailModal">Close</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <section class="section calendar-section" id="calendar-section" aria-labelledby="calendarHeading">
      <div class="container">
        <div class="section-header text-center">
          <span class="section-eyebrow">Live Schedule</span>
          <h2 id="calendarHeading">Availability Calendar</h2>
          <p>View current reservations across all campus facilities and vehicles. Click any event for schedule details, or select a date to check availability.</p>
        </div>

        <div class="calendar-wrapper">
          <div id="calendar"></div>

          <div class="calendar-legend d-flex flex-wrap" aria-label="Facility color legend">
            <div class="legend-item">
              <span class="legend-dot" style="background:#2563eb" aria-hidden="true"></span>
              Gymnasium
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#7c3aed" aria-hidden="true"></span>
              Chapel
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#16a34a" aria-hidden="true"></span>
              Guest House/College H.E
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#ea580c" aria-hidden="true"></span>
              Field/Oval
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#dc2626" aria-hidden="true"></span>
              SDMC Conference Room
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#0d9488" aria-hidden="true"></span>
              Laboratory
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#d97706" aria-hidden="true"></span>
              Student Center
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#334155" aria-hidden="true"></span>
              Classroom
            </div>
            <div class="legend-item">
              <span class="legend-dot" style="background:#db2777" aria-hidden="true"></span>
              Vehicle
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <div class="modal-overlay" id="eventModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
      <h2 id="modalTitle">Booking Details</h2>
      <div class="modal-details" id="modalDetails"></div>
      <div style="margin-top:var(--space-lg);">
        <button type="button" class="btn btn-primary" onclick="closeEventModal()">Close</button>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="dateAvailModal" role="dialog" aria-modal="true" aria-labelledby="dateAvailTitle">
    <div class="modal date-avail-modal">
      <div class="date-avail-header">
        <div>
          <div class="date-avail-badge">Facility Availability</div>
          <h2 id="dateAvailTitle">&mdash;</h2>
        </div>
        <button type="button" class="date-avail-close" aria-label="Close availability modal" onclick="closeDateAvailModal()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <p class="date-avail-subtitle">Select an available facility to book it for this date.</p>
      <div id="dateAvailContent"></div>
    </div>
  </div>

  <footer class="footer">
    <div class="container">
      <div class="footer-content">
        <div class="footer-brand">
          <div class="brand-name">San Isidro College</div>
          <p>Digital Reservation System for campus facilities, classrooms, equipment, and school vehicles.</p>
        </div>
        <div class="footer-links">
          <h4>Quick Links</h4>
          <a href="{{ url('/') }}">Home</a>
          <a href="{{ url('/portal') }}">Requester Portal</a>
          <a href="{{ url('/booking') }}">Make a Reservation</a>
          <a href="{{ url('/admin') }}">FIC and Admin Portal</a>
        </div>
        <div class="footer-links">
          <h4>Office of Facility In-Charge</h4>
          <a href="mailto:reservations@sicreservations.com">reservations@sicreservations.com</a>
          <span class="footer-address">Impalambong, Malaybalay City, Bukidnon</span>
        </div>
      </div>
      <div class="footer-bottom">
        <p>&copy; 2026 San Isidro College. All rights reserved.</p>
      </div>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/vue@3.5.13/dist/vue.global.prod.js"></script>
  <script src="{{ asset('dist/home.min.js?v=26') }}"></script>
</body>
</html>
