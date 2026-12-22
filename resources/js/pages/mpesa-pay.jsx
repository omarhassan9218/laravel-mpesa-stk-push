import axios from "axios";
import { useState } from "react";

export default function MpesaPayment() {
    const [phone, setPhone] = useState("");
    const [loading, setLoading] = useState(false);
    const [message, setMessage] = useState("");

    const payWithMpesa = async () => {
        setLoading(true);

        try {
            await axios.post(
                "/mpesa/stk-push",
                {
                    phone,
                    amount: 1500,
                    reference: "ADM001",
                }
            );

            setMessage(
                "Check your phone and enter your M-Pesa PIN."
            );
        } catch (error) {
            setMessage(
                error.response?.data?.message
                ?? error.response?.data?.errorMessage
                ?? "Payment request failed. Please try again."
            );
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="space-y-4">
            <input
                type="tel"
                placeholder="2547XXXXXXXX"
                value={phone}
                onChange={(e) => setPhone(e.target.value)}
                className="border rounded-lg p-3"
            />

            <button
                onClick={payWithMpesa}
                disabled={loading}
                className="bg-blue-600 text-white px-5 py-3 rounded-lg"
            >
                {loading ? "Processing..." : "Pay with M-Pesa"}
            </button>

            <p>{message}</p>
        </div>
    );
}