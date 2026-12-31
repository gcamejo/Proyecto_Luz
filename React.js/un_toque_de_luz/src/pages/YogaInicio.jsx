import React, { useEffect } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useSelector } from 'react-redux'
import { BsClock, BsFlower1 } from 'react-icons/bs'
import '../Styles/YogaInicio.css'
import '../Styles/TerapiasButton.css'

const practicas = [
  { title: 'Yoga', image: '/imagenes-sitio/yoga/principal.jpg', description: 'Encuentra el equilibrio perfecto entre cuerpo, mente y espíritu.' },
  { title: 'Constelaciones', image: '/imagenes-sitio/yoga/Constelaciones4.jpg', description: 'Un espacio de escucha para mirar tus vínculos desde otra perspectiva.' },
  { title: 'Sonido y pausa', image: '/imagenes-sitio/yoga/CuencoAgua.png', description: 'Regalate un momento de quietud y atención plena.' },
  { title: 'Cuencoterapia', image: '/imagenes-sitio/yoga/Cuencoterapia4.jpg', description: 'Dejá que el sonido acompañe un descanso profundo y reparador.' },
]

const YogaInicio = () => {
  const { key } = useLocation()
  const { token } = useSelector(state => state.token)

  useEffect(() => {
    window.scrollTo(0, 0)
  }, [key])

  return (
    <div className="yoga-inicio">
      <section className="yoga-inicio-hero">
        <div className="yoga-inicio-hero-content">
          <p className="yoga-inicio-eyebrow">Bienestar · encuentros · luz</p>
          <h1>Un toque de Luz para volver a vos.</h1>
          <p className="yoga-inicio-intro">Un espacio para respirar, moverte y hacer una pausa.</p>
          <div className="yoga-inicio-actions">
            <Link className="yoga-inicio-button" to="/comenzar-yoga">Quiero comenzar yoga</Link>
            <Link className="yoga-inicio-button yoga-inicio-button-secondary" to="/comenzar-yoga#horarios"><BsClock aria-hidden="true" />Ver horarios</Link>
          </div>
        </div>
      </section>

      <section className="yoga-inicio-practicas" aria-labelledby="yoga-inicio-practicas-title">
        <div className="yoga-inicio-heading">
          <p className="yoga-inicio-eyebrow">Encontrá tu momento</p>
          <h2 id="yoga-inicio-practicas-title">Prácticas para sentirte bien</h2>
          <p>Explorá propuestas que invitan a bajar el ritmo y conectar con el presente.</p>
        </div>
        <div className="yoga-inicio-grid">
          {practicas.map(practica => (
            <article className="yoga-inicio-practica" key={practica.title}>
              <div className="yoga-inicio-image">
                <img src={practica.image} alt="" />
                <h3>{practica.title}</h3>
              </div>
              <p>{practica.description}</p>
            </article>
          ))}
        </div>
        <Link className="terapias-button yoga-inicio-more" to="/actividades"><BsFlower1 aria-hidden="true" />Ver terapias holísticas <span aria-hidden="true">→</span></Link>
      </section>

      <section className="yoga-inicio-close">
        <p className="yoga-inicio-eyebrow">Tu próximo paso</p>
        <h2>Hacé lugar para sentirte mejor.</h2>
        <Link className="terapias-button" to="/actividades"><BsFlower1 aria-hidden="true" />Explorá las terapias holísticas</Link>
        <p>{token ? <Link to="/perfil">Ir a mi cuenta</Link> : <>¿Ya sos parte? <Link to="/login">Ingresá a tu cuenta</Link></>}</p>
      </section>
    </div>
  )
}

export default YogaInicio
