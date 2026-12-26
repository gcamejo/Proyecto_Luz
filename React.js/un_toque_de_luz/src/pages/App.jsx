import { BrowserRouter, Route, Routes} from "react-router-dom"
import { useSelector } from 'react-redux'


import '../Styles/App.css'
import '../Styles/Navbar.css'


import Navbar from "../components/Navbar"
import RouteSeo from "../components/RouteSeo"


import Inicio from "./Inicio"
import Actividades from "./Actividades"
//import VerTurnos from "./VerTurnos"
//import TurnoCreate from "./TurnoCreate"
import Login from "./Login"
import VerFichas from "./VerFichas"
import FichaCreate from "./FichaCreate"
import RutaNovalida from "../components/RutaNovalida"
//import TurnoEdit from "./TurnoEdit"
//import TurnoDelete from "./TurnoDelete"
import FichaDelete from "./FichaDelete"
import FichaEdit from "./FichaEdit"
//import VerTurnosPorDias from "./VerTurnosPorDias"
//import AdminServicio from "./AdminServicio"
//import AdminHorarios from "./AdminHorarios"
import Footer from "../components/Footer"
import LegalConsentGate from "../components/LegalConsentGate"
import ActividadesEdit from "./ActividadesEdit"
import ActividadesCreate from "./ActividadesCreate"
import BookingStudent from "./BookingStudent"
import BookingAdmin from "./BookingAdmin"
import MyBookings from "./MyBookings"
import AdminPagos from "./AdminPagos"
import MisPagos from "./MisPagos"
import TurnosClases from "./TurnosClases"
import YogaProgram from "./YogaProgram"
import YogaInicio from "./YogaInicio"
import MueblesLed from "./MueblesLed"
import BalanceFitboard from "./BalanceFitboard"
import Perfil from "./Perfil"
import LegalPage from "./LegalPage"
import Contacto from "./Contacto"
import PasswordRecovery from "./PasswordRecovery"
import EmailVerification from "./EmailVerification"





function App() {


const {token} = useSelector((estado=>estado.token))
const {usuarioLogueado} = useSelector((estado=>estado.usuarioLogueado))

return (
  <>

  
  <BrowserRouter>
    <RouteSeo/>
    <LegalConsentGate>
          <header>

              <Navbar/>

          </header>
          <main>

                <Routes >
                  <Route path="*" element={<RutaNovalida/>}/>
                  <Route path="/" element={<Inicio/>}/>
                  <Route path="/inicio-yoga" element={<YogaInicio/>}/>
                  <Route path="/comenzar-yoga" element={<YogaProgram/>}/>
                  <Route path="/yoga" element={<YogaProgram/>}/>
                  <Route path="/muebles-led" element={<MueblesLed/>}/>
                  <Route path="/balance-fitboard" element={<BalanceFitboard/>}/>
                  <Route path="/actividades" element={<Actividades admin={false}/>}/>
                  <Route path="/contacto" element={<Contacto/>}/>
                  <Route path="/login" element={<Login/>}/>
                  <Route path="/recuperar-contrasena" element={<PasswordRecovery/>}/>
                  <Route path="/verificar-email" element={<EmailVerification/>}/>
                  <Route path="/cargarFicha/" element={<FichaCreate/>}/>
                  <Route path="/privacidad" element={<LegalPage/>}/>
                  <Route path="/terminos" element={<LegalPage/>}/>
                  {token ?
                          <>
                          <Route path="/perfil" element={<Perfil/>}/>
                          <Route path="/miPerfil" element={<Perfil/>}/>
                          {/*<Route path="/verTurnos" element={<VerTurnos/>}/>
                          <Route path="/verTurnosPorDias" element={<VerTurnosPorDias/>}/>
                          <Route path="/cargarTurno" element={<TurnoCreate/>}/>
                          <Route path="/editarTurno/:id" element={<TurnoEdit/>}/>
                          <Route path="/borrarTurno/:id" element={<TurnoDelete/>}/>*/}
                          <Route path="/verFichas" element={<VerFichas/>}/>
                          <Route path="/editarFicha/:id" element={<FichaEdit/>}/>
                          <Route path="/borrarFicha/:id" element={<FichaDelete/>}/>
                          {/*<Route path="/adminServicios" element={<AdminServicio/>}/>
                          <Route path="/adminHorarios" element={<AdminHorarios/>}/>*/}
                          {usuarioLogueado?.perfil === 'Admin' && <Route path="/adminActividades" element={<Actividades admin={true}/>}/>}
                          {usuarioLogueado?.perfil === 'Admin' && <Route path="/nuevaActividad" element={<ActividadesCreate/>}/>}
                          {usuarioLogueado?.perfil === 'Admin' && <Route path="/editarActividad/:id" element={<ActividadesEdit/>}/>}
                          <Route path="/reservarCiclo" element={<BookingStudent/>}/>
                          <Route path="/misReservas" element={<MyBookings/>}/>
                          {token && <Route path="/adminTurnos" element={<TurnosClases/>}/>}
                          {token && <Route path="/adminReservas" element={<BookingAdmin/>}/>}
                          <Route path="/misPagos" element={<MisPagos/>}/>
                          {token && <Route path="/adminPagos" element={<AdminPagos/>}/>}
                          </> 
                          :
                          ''}
                </Routes>
        </main>
          
        <footer>
                <Footer/>    

        </footer>
    </LegalConsentGate>
  </BrowserRouter>
          
  

  
  
    
    </>
  )
}

export default App
