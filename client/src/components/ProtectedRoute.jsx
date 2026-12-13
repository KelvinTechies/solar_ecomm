import { Navigate, Outlet } from "react-router-dom";
import { useEffect, useState } from "react";
import api from "../services/api";

// Protected Route wrapper component
const ProtectedRoute = () => {
  const [status, setStatus] = useState("checking");

  useEffect(() => {
    let active = true;

    api.get("/api/user")
      .then((response) => {
        if (!active) return;
        const role = response.data?.data?.role;
        setStatus(role === "admin" ? "allowed" : "forbidden");
      })
      .catch(() => {
        if (active) setStatus("forbidden");
      });

    return () => {
      active = false;
    };
  }, []);

  if (status === "checking") return null;
  if (status === "allowed") return <Outlet />;
  return <Navigate to="/login" replace />;
};

export default ProtectedRoute;