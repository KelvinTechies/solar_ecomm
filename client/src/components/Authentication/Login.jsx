import React, { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import {
  clearError,
  login,
  selectAuthError,
  selectAuthLoading,
  selectIsAuthenticated,
} from "../../reducx/authSlice";
import { NavLink, useNavigate } from "react-router-dom";
import api from "../../services/api";

const Login = () => {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [l_loading, setLloading] = useState(false);

  const [otpStep, setOtpStep] = useState(false);
  const [pendingUserId, setPendingUserId] = useState(null);
  const [otp, setOtp] = useState("");
  const [otpLoading, setOtpLoading] = useState(false);
  const [otpFeedback, setOtpFeedback] = useState(null);

  const dispatch = useDispatch();
  const error = useSelector(selectAuthError);
  const loading = useSelector(selectAuthLoading);
  const navigate = useNavigate();

  const isAuthenticated = useSelector(selectIsAuthenticated);

  useEffect(() => {
    if (isAuthenticated) {
      navigate("/dashboard");
    }
  }, [isAuthenticated, navigate]);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLloading(true);
    setOtpFeedback(null);
    try {
      const resultAction = await dispatch(login({ email, password }));

      if (login.fulfilled.match(resultAction)) {
        navigate("/dashboard");
      } else if (
        login.rejected.match(resultAction) &&
        resultAction.payload?.verification_required &&
        resultAction.payload?.user_id
      ) {
        setPendingUserId(resultAction.payload.user_id);
        setOtpStep(true);
        setOtpFeedback({
          type: "info",
          text:
            resultAction.payload.message ||
            "A 6-character verification code has been sent to your email.",
        });
      }
    } catch (err) {
      console.error("Login failed:", err);
    } finally {
      setLloading(false);
    }
  };

  const handleVerifyOtp = async (e) => {
    e.preventDefault();
    const trimmedOtp = otp.trim();
    if (!/^[a-zA-Z0-9]{6}$/.test(trimmedOtp)) {
      setOtpFeedback({
        type: "danger",
        text: "Please enter the exact 6-character alphanumeric code (case-sensitive).",
      });
      return;
    }

    setOtpLoading(true);
    setOtpFeedback(null);
    try {
      await api.post(
        "/api/verify-otp",
        { user_id: pendingUserId, otp: trimmedOtp },
        { headers: { "Content-Type": "application/json" } }
      );

      dispatch(clearError());
      setOtpStep(false);
      setOtp("");

      const loginAction = await dispatch(login({ email, password }));
      if (login.fulfilled.match(loginAction)) {
        navigate("/dashboard");
      } else {
        setOtpFeedback({
          type: "success",
          text: "Email verified successfully. Please click Login to continue.",
        });
      }
    } catch (err) {
      setOtpFeedback({
        type: "danger",
        text:
          err.response?.data?.message ||
          "Verification failed. Check uppercase and lowercase letters and try again.",
      });
    } finally {
      setOtpLoading(false);
    }
  };

  const handleResendOtp = async () => {
    if (!pendingUserId) return;
    setOtpLoading(true);
    setOtpFeedback(null);
    try {
      const response = await api.post(
        "/api/resend-otp",
        { user_id: pendingUserId },
        { headers: { "Content-Type": "application/json" } }
      );
      setOtpFeedback({
        type: "success",
        text:
          response.data?.message ||
          "A new verification code has been sent to your email.",
      });
    } catch (err) {
      setOtpFeedback({
        type: "danger",
        text:
          err.response?.data?.message || "Failed to resend verification code.",
      });
    } finally {
      setOtpLoading(false);
    }
  };

  const handleClearError = () => {
    dispatch(clearError());
  };

  return (
    <div className="container my-5">
      <div className="row justify-content-center">
        <div className="col-12 col-md-6 col-lg-4">
          <div className="card">
            <div className="card-body">
              <h4 className="text-center">
                {otpStep ? "Verify Email" : "Login"}
              </h4>

              {otpFeedback && (
                <div className={`alert alert-${otpFeedback.type}`}>
                  {otpFeedback.text}
                </div>
              )}

              {!otpStep && error && (
                <div className="alert alert-danger" onClick={handleClearError}>
                  {error.message}
                </div>
              )}

              {!otpStep ? (
                <form onSubmit={handleSubmit}>
                  <div className="form-group">
                    <label htmlFor="email">Email</label>
                    <input
                      type="email"
                      className="form-control"
                      id="email"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      required
                    />
                  </div>
                  <div className="form-group mt-2">
                    <label htmlFor="password">Password</label>
                    <input
                      type="password"
                      className="form-control"
                      id="password"
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      required
                    />
                  </div>
                  <button
                    type="submit"
                    className="btn btn-primary mt-3"
                    disabled={loading || l_loading}
                  >
                    {loading || l_loading ? "Please wait ..." : "Login"}
                  </button>
                  <div className="float-right align-items-center btn btn-info mt-3">
                    <NavLink to="/forgot-password" className="text-white">
                      Forgot password?
                    </NavLink>
                  </div>
                </form>
              ) : (
                <form onSubmit={handleVerifyOtp}>
                  <div className="form-group">
                    <label htmlFor="otp">Verification Code (Case-Sensitive)</label>
                    <input
                      type="text"
                      className="form-control mt-1"
                      id="otp"
                      maxLength={6}
                      autoCapitalize="none"
                      autoCorrect="off"
                      spellCheck={false}
                      placeholder="Enter 6-character code"
                      value={otp}
                      onChange={(e) =>
                        setOtp(e.target.value.replace(/[^a-zA-Z0-9]/g, ""))
                      }
                      required
                    />
                    <small className="form-text text-muted">
                      Enter uppercase and lowercase letters exactly as shown in
                      your email.
                    </small>
                  </div>
                  <button
                    type="submit"
                    className="btn btn-primary mt-3 w-100"
                    disabled={otpLoading || otp.length !== 6}
                  >
                    {otpLoading ? "Verifying..." : "Verify & Login"}
                  </button>
                  <div className="d-flex justify-content-between mt-3">
                    <button
                      type="button"
                      className="btn btn-link p-0"
                      disabled={otpLoading}
                      onClick={handleResendOtp}
                    >
                      Resend Code
                    </button>
                    <button
                      type="button"
                      className="btn btn-link p-0 text-secondary"
                      disabled={otpLoading}
                      onClick={() => {
                        setOtpStep(false);
                        setOtp("");
                        setOtpFeedback(null);
                      }}
                    >
                      Back to Login
                    </button>
                  </div>
                </form>
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};

export default Login;
