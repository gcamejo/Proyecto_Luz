import React from 'react'
import { Link } from 'react-router-dom'
import '../Styles/Inicio.css'

const Inicio = () => {
  return (
    <div className="inicio-page">
      <section className="inicio-propuestas" aria-labelledby="propuestas-title">
        <div className="inicio-section-heading">
          <p className="inicio-eyebrow">Un toque de Luz</p>
          <h1 id="propuestas-title">Una misma Luz, distintas propuestas</h1>
          <p>Elegí el camino que querés explorar.</p>
        </div>
        <div className="inicio-propuestas-grid">
          <Link className="inicio-propuesta inicio-propuesta-bienestar" to="/inicio-yoga" aria-labelledby="inicio-yoga">
            <img className="inicio-propuesta-logo" src="/imagenes-sitio/yoga/logo_yoga.png" alt="" />
            <p className="inicio-propuesta-number">01 / Bienestar</p>
            <h2 id="inicio-yoga">Yoga & Espacio Holistico</h2>
            <p>Un espacio para respirar, moverte y hacer una pausa.</p>
            <span className="inicio-propuesta-link">Explorar yoga y bienestar <span aria-hidden="true">→</span></span>
          </Link>
          <Link className="inicio-propuesta inicio-propuesta-balance" to="/balance-fitboard" aria-labelledby="inicio-balance">
            <img className="inicio-propuesta-logo" src="/imagenes-sitio/balance-fitboard/logo_balance.jpg" alt="" />
            <p className="inicio-propuesta-number">02 / Movimiento</p>
            <h2 id="inicio-balance">Balance Fitboard</h2>
            <p>Un espacio para explorar el movimiento y el equilibrio.</p>
            <span className="inicio-propuesta-link">Explorar Balance Fitboard <span aria-hidden="true">→</span></span>
          </Link>
          <Link className="inicio-propuesta inicio-propuesta-led" to="/muebles-led" aria-labelledby="inicio-led">
            <span className="inicio-propuesta-logo inicio-propuesta-logo-led">
              <img src="/imagenes-sitio/muebles-led/logo_muebles_led.png" alt="" />
            </span>
            <p className="inicio-propuesta-number">03 / Eventos</p>
            <h2 id="inicio-led">Muebles LED</h2>
            <p>Una propuesta luminosa para acompañar tus encuentros.</p>
            <span className="inicio-propuesta-link">Explorar muebles LED <span aria-hidden="true">→</span></span>
          </Link>
        </div>
      </section>
    </div>
  )
}

export default Inicio
